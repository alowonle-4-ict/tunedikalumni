<?php
/**
 * Paystack callback for donation payments.
 * No login required — anyone can land here after paying.
 */
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/paystack.php';

$reference = trim($_GET['reference'] ?? '');

if ($reference === '') {
    redirect(BASE_URL);
}

$db = getDB();

// Load the pending donation record
$stmt = $db->prepare(
    'SELECT dp.*, dc.slug, dc.title
     FROM donation_payments dp
     JOIN donation_campaigns dc ON dc.id = dp.campaign_id
     WHERE dp.reference = :ref LIMIT 1'
);
$stmt->execute([':ref' => $reference]);
$donation = $stmt->fetch();

if (!$donation) {
    // Unknown reference — redirect home
    redirect(BASE_URL);
}

$donateUrl = BASE_URL . '/pages/donate.php?ref=' . $donation['slug'];

// Already processed? Redirect back to the campaign page
if ($donation['status'] === 'success') {
    setFlash('info', 'This donation was already recorded. Thank you!');
    redirect($donateUrl . '&donated=1');
}

// Verify with Paystack
$result = paystackVerify($reference);

if ($result['ok']) {
    $db->prepare(
        'UPDATE donation_payments
         SET status = "success", amount = :amt, updated_at = NOW()
         WHERE reference = :ref'
    )->execute([
        ':amt' => $result['amount'],  // use the verified amount from Paystack
        ':ref' => $reference,
    ]);

    redirect($donateUrl . '&donated=1');
} else {
    // Mark as failed
    $db->prepare(
        'UPDATE donation_payments SET status = "failed", updated_at = NOW() WHERE reference = :ref'
    )->execute([':ref' => $reference]);

    setFlash('error',
        '<i class="bi bi-x-circle-fill me-2"></i>'
        . 'Payment could not be verified: ' . htmlspecialchars($result['error'], ENT_QUOTES)
        . '. Please contact us if money was deducted from your account.'
    );
    redirect($donateUrl);
}
