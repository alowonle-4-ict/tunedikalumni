<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user   = currentUser();
$userId = (int)$user['id'];
$db     = getDB();

$loanId = (int)($_GET['loan_id'] ?? 0);

// Fetch this guarantor's record
$gStmt = $db->prepare(
    'SELECT lg.*, l.amount, l.purpose, l.bank_name, l.account_number, l.account_name,
            l.repayment_period, l.monthly_amount,
            l.status AS loan_status, l.user_id AS borrower_id,
            u.first_name AS b_first, u.last_name AS b_last, u.email AS b_email,
            m.membership_id
     FROM loan_guarantors lg
     JOIN loans l ON l.id = lg.loan_id
     JOIN users u ON u.id = l.user_id
     LEFT JOIN memberships m ON m.user_id = l.user_id
     WHERE lg.loan_id = :lid AND lg.guarantor_user_id = :uid LIMIT 1'
);
$gStmt->execute([':lid' => $loanId, ':uid' => $userId]);
$guarantorRecord = $gStmt->fetch();

if (!$guarantorRecord) {
    setFlash('danger', 'Invalid guarantee request or you are not a selected guarantor for this loan.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

// ── Handle response ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $reason = trim($_POST['reject_reason'] ?? '');

    if ($action === 'accept') {
        $db->prepare(
            "UPDATE loan_guarantors SET status = 'accepted', responded_at = NOW()
             WHERE loan_id = :lid AND guarantor_user_id = :uid"
        )->execute([':lid' => $loanId, ':uid' => $userId]);

        $gName = htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES);

        // If both guarantors have accepted, move loan to pending_admin
        if (loanGuarantorsAllAccepted($loanId)) {
            $db->prepare("UPDATE loans SET status = 'pending_admin' WHERE id = :id")
               ->execute([':id' => $loanId]);

            // Notify applicant
            pushNotification(
                (int)$guarantorRecord['borrower_id'],
                'Loan Application Update',
                'Both guarantors have accepted. Your loan application is now under admin review.',
                BASE_URL . '/pages/my_loans.php',
                'success'
            );

            // Notify all admin users
            $admins = $db->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
            $borrowerName = htmlspecialchars(
                $guarantorRecord['b_first'] . ' ' . $guarantorRecord['b_last'], ENT_QUOTES
            );
            foreach ($admins as $admin) {
                pushNotification(
                    (int)$admin['id'],
                    'New Loan Awaiting Review',
                    "{$borrowerName} has a new loan application ready for admin review (both guarantors accepted).",
                    BASE_URL . '/admin/loans.php',
                    'info'
                );
            }
        } else {
            // Notify applicant that one guarantor accepted
            pushNotification(
                (int)$guarantorRecord['borrower_id'],
                'Guarantor Accepted',
                "{$gName} has accepted to be your loan guarantor. Waiting for the other guarantor.",
                BASE_URL . '/pages/my_loans.php',
                'info'
            );
        }

        logAudit($userId, 'loan_guarantee_accept', "Accepted guarantor for loan #{$loanId}");
        setFlash('success', 'You have accepted to be a guarantor for this loan.');

    } elseif ($action === 'reject') {
        $db->prepare(
            "UPDATE loan_guarantors SET status = 'rejected', responded_at = NOW(), reject_reason = :r
             WHERE loan_id = :lid AND guarantor_user_id = :uid"
        )->execute([':r' => $reason, ':lid' => $loanId, ':uid' => $userId]);

        // Reject the whole loan application
        $db->prepare("UPDATE loans SET status = 'rejected', admin_notes = :notes WHERE id = :id")
           ->execute([
               ':notes' => 'Rejected by guarantor: ' . ($reason ?: 'No reason given'),
               ':id'    => $loanId,
           ]);

        $gName = htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES);
        pushNotification(
            (int)$guarantorRecord['borrower_id'],
            'Loan Application Declined',
            "{$gName} has declined to be your guarantor. Your loan application has been cancelled. Please submit a new application with different guarantors.",
            BASE_URL . '/pages/my_loans.php',
            'danger'
        );

        logAudit($userId, 'loan_guarantee_reject', "Rejected guarantor for loan #{$loanId}");
        setFlash('warning', 'You have declined the guarantor request. The loan application has been cancelled.');
    }

    redirect(BASE_URL . '/pages/dashboard.php');
}

$pageTitle = 'Loan Guarantor Request';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-4" style="max-width:600px">
  <?= renderFlash() ?>

  <div class="card border-0 shadow">
    <div class="card-header bg-warning text-dark fw-bold py-3">
      <i class="bi bi-shield-exclamation me-2 fs-5"></i>Loan Guarantor Request
    </div>
    <div class="card-body p-4">

      <?php if ($guarantorRecord['status'] !== 'pending'): ?>
        <div class="alert alert-info">
          <i class="bi bi-info-circle me-2"></i>
          You have already <strong><?= $guarantorRecord['status'] === 'accepted' ? 'accepted' : 'declined' ?></strong>
          this guarantor request.
        </div>
        <a href="<?= BASE_URL ?>/pages/dashboard.php" class="btn btn-outline-primary">
          <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
        </a>
      <?php elseif ($guarantorRecord['loan_status'] === 'rejected'): ?>
        <div class="alert alert-danger">
          <i class="bi bi-x-circle me-2"></i>This loan application has already been cancelled.
        </div>
        <a href="<?= BASE_URL ?>/pages/dashboard.php" class="btn btn-outline-primary">
          <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
        </a>
      <?php else: ?>

        <p class="mb-4">
          <strong><?= htmlspecialchars($guarantorRecord['b_first'] . ' ' . $guarantorRecord['b_last'], ENT_QUOTES) ?></strong>
          (<?= htmlspecialchars($guarantorRecord['membership_id'] ?? 'N/A', ENT_QUOTES) ?>)
          has requested you to stand as a guarantor for the following loan:
        </p>

        <table class="table table-bordered table-sm mb-4">
          <tr>
            <th class="table-light" style="width:40%">Loan Amount</th>
            <td><strong class="text-primary fs-5"><?= formatCurrency((float)$guarantorRecord['amount']) ?></strong></td>
          </tr>
          <tr>
            <th class="table-light">Purpose</th>
            <td><?= nl2br(htmlspecialchars($guarantorRecord['purpose'], ENT_QUOTES)) ?></td>
          </tr>
          <tr>
            <th class="table-light">Repayment Period</th>
            <td><?= (int)$guarantorRecord['repayment_period'] ?> month(s)</td>
          </tr>
          <tr>
            <th class="table-light">Monthly Repayment</th>
            <td>
              <?= formatCurrency((float)$guarantorRecord['monthly_amount']) ?> + ₦150 fee
              = <strong><?= formatCurrency((float)$guarantorRecord['monthly_amount'] + 150) ?>/month</strong>
            </td>
          </tr>
          <tr>
            <th class="table-light">Disbursement Account</th>
            <td>
              <div class="fw-semibold"><?= htmlspecialchars($guarantorRecord['account_name'] ?? '', ENT_QUOTES) ?></div>
              <div class="small text-muted">
                <?= htmlspecialchars($guarantorRecord['bank_name'] ?? '', ENT_QUOTES) ?>
                &nbsp;·&nbsp;
                <span class="font-monospace"><?= htmlspecialchars($guarantorRecord['account_number'] ?? '', ENT_QUOTES) ?></span>
              </div>
            </td>
          </tr>
        </table>

        <div class="alert alert-warning small">
          <i class="bi bi-exclamation-triangle me-1"></i>
          <strong>Important:</strong> By accepting, you agree that if this member fails to repay,
          you may be held responsible. You also cannot apply for your own loan until this loan is fully repaid.
          If you decline, this loan application will be cancelled.
        </div>

        <form method="POST">
          <?= csrfField() ?>

          <div class="mb-3" id="rejectReasonBlock" style="display:none">
            <label class="form-label fw-semibold">Reason for declining (optional)</label>
            <textarea name="reject_reason" class="form-control" rows="2"
                      placeholder="You may briefly state your reason..."></textarea>
          </div>

          <div class="d-flex gap-3">
            <button type="submit" name="action" value="accept"
                    class="btn btn-success fw-semibold flex-fill"
                    onclick="return confirm('Confirm: You accept to be a guarantor for this loan?')">
              <i class="bi bi-check-circle me-2"></i>Accept as Guarantor
            </button>
            <button type="button" class="btn btn-outline-danger flex-fill" id="showRejectBtn">
              <i class="bi bi-x-circle me-2"></i>Decline
            </button>
          </div>

          <div id="rejectSubmitBlock" style="display:none" class="mt-3">
            <button type="submit" name="action" value="reject"
                    class="btn btn-danger w-100 fw-semibold"
                    onclick="return confirm('Declining will cancel the entire loan application. Proceed?')">
              <i class="bi bi-x-circle me-2"></i>Confirm Decline
            </button>
          </div>

        </form>
      <?php endif; ?>

    </div>
  </div>
</div>

<script>
document.getElementById('showRejectBtn')?.addEventListener('click', function() {
  document.getElementById('rejectReasonBlock').style.display = '';
  document.getElementById('rejectSubmitBlock').style.display = '';
  this.style.display = 'none';
});
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
