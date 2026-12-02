<?php
/**
 * TUNEDIK — Paystack Callback / Verification Handler
 * Paystack redirects here after online payment.
 */
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/paystack.php';
require_once ROOT_PATH . '/includes/mailer.php';
requireLogin();
ensureDuesSchema();

$reference = trim($_GET['reference'] ?? '');

if (empty($reference)) {
    setFlash('error', 'Invalid payment reference.');
    redirect(BASE_URL . '/pages/payment.php');
}

$db     = getDB();
$userId = (int)currentUserId();

// Find the pending payment by reference & user
$stmt = $db->prepare(
    'SELECT * FROM payments WHERE reference = :ref AND user_id = :uid LIMIT 1'
);
$stmt->execute([':ref' => $reference, ':uid' => $userId]);
$payment = $stmt->fetch();

if (!$payment) {
    setFlash('error', 'Payment record not found.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

// Already processed — avoid re-processing on page refresh
if ($payment['status'] === 'success') {
    setFlash('info', 'This payment was already verified. Your membership is active.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

// Verify with Paystack
$verify = paystackVerify($reference);

if (!$verify['ok']) {
    // Mark as failed
    $db->prepare(
        'UPDATE payments SET status = "failed", notes = :note, updated_at = NOW() WHERE id = :id'
    )->execute([':note' => $verify['error'], ':id' => (int)$payment['id']]);

    setFlash('error', 'Payment verification failed: ' . $verify['error']);
    redirect(BASE_URL . '/pages/payment.php');
}

// ── Success: mark payment, activate membership ─────────────
$db->prepare(
    'UPDATE payments
     SET status = "success",
         paystack_reference = :pref,
         amount = :amt,
         updated_at = NOW()
     WHERE id = :id'
)->execute([
    ':pref' => $verify['data']['reference'] ?? $reference,
    ':amt'  => $verify['amount'],
    ':id'   => (int)$payment['id'],
]);

$membership = finalizePaymentSuccess($payment);
$user       = currentUser();

// Send email
if ($membership) {
    sendPaymentConfirmationEmail($user, $membership, $verify['amount']);
}

setFlash('success', 'Payment successful! Your membership is now active. Membership ID: ' . ($membership['membership_id'] ?? ''));
redirect(BASE_URL . '/pages/dashboard.php');
