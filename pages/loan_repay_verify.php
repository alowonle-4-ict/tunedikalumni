<?php
/**
 * TUNEDIK — Paystack Callback for Loan Repayments
 */
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/paystack.php';
requireLogin();

$reference = trim($_GET['reference'] ?? '');
$userId    = (int)currentUserId();
$db        = getDB();

if (empty($reference)) {
    setFlash('danger', 'Invalid payment reference.');
    redirect(BASE_URL . '/pages/my_loans.php');
}

// Find the pending repayment by reference
$stmt = $db->prepare(
    "SELECT lr.*, l.user_id AS borrower_id
     FROM loan_repayments lr
     JOIN loans l ON l.id = lr.loan_id
     WHERE lr.reference = :ref AND l.user_id = :uid
       AND lr.status = 'pending' AND lr.method = 'paystack'
     LIMIT 1"
);
$stmt->execute([':ref' => $reference, ':uid' => $userId]);
$repayment = $stmt->fetch();

if (!$repayment) {
    setFlash('danger', 'Repayment record not found or already processed.');
    redirect(BASE_URL . '/pages/my_loans.php');
}

// Verify with Paystack
$verify = paystackVerify($reference);

if (!$verify['ok']) {
    $db->prepare(
        "UPDATE loan_repayments SET status = 'pending', notes = :n WHERE id = :id"
    )->execute([':n' => 'Paystack verification failed: ' . $verify['error'], ':id' => $repayment['id']]);

    setFlash('danger', 'Payment verification failed: ' . $verify['error'] . '. Please contact admin if you were charged.');
    redirect(BASE_URL . '/pages/my_loans.php');
}

// Update reference with Paystack's canonical reference and confirm
$db->prepare(
    "UPDATE loan_repayments SET reference = :ref WHERE id = :id"
)->execute([':ref' => $verify['data']['reference'] ?? $reference, ':id' => $repayment['id']]);

confirmLoanRepayment(
    (int)$repayment['id'],
    (int)$repayment['loan_id'],
    (float)$repayment['principal_amount'],
    date('Y-m-d'),
    $userId
);

logAudit($userId, 'loan_repayment_online', "Online repayment of " . formatCurrency((float)$repayment['principal_amount']) . " for loan #{$repayment['loan_id']}");
setFlash('success', 'Payment of ' . formatCurrency((float)$repayment['total_paid']) . ' confirmed (including ₦150 fee). Thank you!');
redirect(BASE_URL . '/pages/my_loans.php');
