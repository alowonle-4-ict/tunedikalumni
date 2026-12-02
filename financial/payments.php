<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/mailer.php';
requireFinancialOrAdmin();
ensureDuesSchema();

$pageTitle = 'Payment Verification';
$activeNav = 'payments';

require_once __DIR__ . '/includes/fin_header.php';

$db = getDB();

// ── POST: Approve / Reject ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action    = $_POST['action']     ?? '';
    $paymentId = (int)($_POST['payment_id'] ?? 0);
    $notes     = trim($_POST['notes'] ?? '');

    if ($paymentId) {
        $stmt = $db->prepare('SELECT * FROM payments WHERE id = :id AND method = "offline" AND status = "pending" LIMIT 1');
        $stmt->execute([':id' => $paymentId]);
        $payment = $stmt->fetch();

        if ($payment) {
            $userId   = (int)$payment['user_id'];
            $approver = (int)currentUserId();
            $user     = getUserById($userId);

            if ($action === 'approve') {
                $db->prepare(
                    'UPDATE payments SET status="success", approved_by=:ab, approved_at=NOW(), notes=:n, updated_at=NOW()
                     WHERE id=:id'
                )->execute([':ab' => $approver, ':n' => $notes, ':id' => $paymentId]);

                $membership = finalizePaymentSuccess($payment);
                $memberName = $user ? ($user['first_name'] . ' ' . $user['last_name']) : 'Member';

                $emailSent = false;
                if ($user && $membership) {
                    $emailSent = sendPaymentApprovedEmail($user, $membership);
                }

                $memId  = $membership['membership_id'] ?? 'N/A';
                $notice = $emailSent ? ' A confirmation email has been sent.' : '';
                setFlash('success',
                    '<i class="bi bi-check-circle-fill me-2"></i>'
                    . '<strong>' . htmlspecialchars($memberName, ENT_QUOTES) . '</strong>'
                    . "'s payment has been <strong>approved</strong>. "
                    . 'Membership ID: <strong class="font-monospace">' . htmlspecialchars($memId, ENT_QUOTES) . '</strong> is now active.'
                    . $notice
                );
            } elseif ($action === 'reject') {
                $db->prepare(
                    'UPDATE payments SET status="rejected", approved_by=:ab, approved_at=NOW(), notes=:n, updated_at=NOW()
                     WHERE id=:id'
                )->execute([':ab' => $approver, ':n' => $notes, ':id' => $paymentId]);

                $emailSent = false;
                if ($user) {
                    $emailSent = sendPaymentRejectedEmail($user, $notes);
                }

                $memberName = $user ? ($user['first_name'] . ' ' . $user['last_name']) : 'Member';
                $notice     = $emailSent ? ' Member has been notified by email.' : '';
                $reasonText = $notes ? ' Reason: <em>' . htmlspecialchars($notes, ENT_QUOTES) . '</em>.' : '';
                setFlash('warning',
                    '<i class="bi bi-x-circle-fill me-2"></i>'
                    . '<strong>' . htmlspecialchars($memberName, ENT_QUOTES) . '</strong>'
                    . "'s payment has been <strong>rejected</strong>."
                    . $reasonText
                    . $notice
                );
            }
        }
    }

    redirect(BASE_URL . '/financial/payments.php');
}

// ── Filter ────────────────────────────────────────────────
$filter = $_GET['filter'] ?? 'pending';
$where  = ['p.method = "offline"'];
$params = [];

if ($filter && in_array($filter, ['pending','success','rejected'], true)) {
    $where[]           = 'p.status = :s';
    $params[':s']      = $filter;
}

$payments = $db->prepare(
    'SELECT p.*, u.first_name, u.last_name, u.email, u.phone,
            m.membership_id,
            a.first_name as ap_first, a.last_name as ap_last
     FROM payments p
     JOIN users u ON u.id = p.user_id
     LEFT JOIN memberships m ON m.user_id = p.user_id
     LEFT JOIN users a ON a.id = p.approved_by
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.created_at DESC'
);
$payments->execute($params);
$payments = $payments->fetchAll();

$counts = [];
foreach (['pending','success','rejected'] as $s) {
    $counts[$s] = $db->query("SELECT COUNT(*) FROM payments WHERE method='offline' AND status='{$s}'")->fetchColumn();
}
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-receipt-cutoff me-2"></i>Offline Payment Verification</h4>
</div>

<?= renderFlash() ?>

<!-- ── Tabs ──────────────────────────────────────────────── -->
<div class="d-flex gap-2 mb-4 flex-wrap">
  <?php
    $tabCfg = [
      'pending'  => ['label' => 'Pending',  'class' => 'warning text-dark'],
      'success'  => ['label' => 'Approved', 'class' => 'success'],
      'rejected' => ['label' => 'Rejected', 'class' => 'danger'],
    ];
    foreach ($tabCfg as $key => $cfg):
  ?>
  <a href="?filter=<?= $key ?>"
     class="btn btn-sm <?= $filter === $key ? 'btn-'.$cfg['class'] : 'btn-outline-'.$cfg['class'] ?>">
    <?= $cfg['label'] ?>
    <span class="badge bg-white text-dark ms-1"><?= $counts[$key] ?></span>
  </a>
  <?php endforeach; ?>
  <a href="?filter=" class="btn btn-sm <?= !$filter ? 'btn-primary' : 'btn-outline-primary' ?>">All</a>
</div>

<!-- ── Table ──────────────────────────────────────────────── -->
<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-custom mb-0">
        <thead>
          <tr>
            <th>Member</th>
            <th>Amount</th>
            <th>Type</th>
            <th>Receipt</th>
            <th>Membership ID</th>
            <th>Status</th>
            <th>Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($payments): ?>
            <?php foreach ($payments as $p): ?>
              <tr>
                <td>
                  <div class="fw-semibold small"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name'], ENT_QUOTES) ?></div>
                  <div class="text-muted" style="font-size:.75rem"><?= htmlspecialchars($p['email'], ENT_QUOTES) ?></div>
                  <div class="text-muted" style="font-size:.7rem"><?= htmlspecialchars($p['phone'] ?? '', ENT_QUOTES) ?></div>
                </td>
                <td class="fw-semibold"><?= formatCurrency((float)$p['amount']) ?></td>
                <td>
                  <?php if (($p['payment_type'] ?? 'dues') === 'registration'): ?>
                    <span class="badge bg-info text-dark">Registration</span>
                  <?php else: ?>
                    <span class="badge bg-primary">Dues<?= $p['dues_period'] ? ' · ' . duesPeriodLabel($p['dues_period']) : '' ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($p['receipt_file']): ?>
                    <?php $ext = strtolower(pathinfo($p['receipt_file'], PATHINFO_EXTENSION)); ?>
                    <?php if ($ext === 'pdf'): ?>
                      <a href="<?= BASE_URL ?>/assets/uploads/receipts/<?= urlencode($p['receipt_file']) ?>"
                         target="_blank" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-file-earmark-pdf"></i> View
                      </a>
                    <?php else: ?>
                      <a href="<?= BASE_URL ?>/assets/uploads/receipts/<?= urlencode($p['receipt_file']) ?>"
                         target="_blank">
                        <img src="<?= BASE_URL ?>/assets/uploads/receipts/<?= urlencode($p['receipt_file']) ?>"
                             class="receipt-thumb" alt="Receipt">
                      </a>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted small">No file</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($p['membership_id']): ?>
                    <code class="small"><?= htmlspecialchars($p['membership_id'], ENT_QUOTES) ?></code>
                  <?php else: ?>
                    <span class="text-muted small">Not yet assigned</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="status-badge badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span>
                  <?php if ($p['approved_by']): ?>
                    <div class="text-muted" style="font-size:.7rem">
                      by <?= htmlspecialchars($p['ap_first'] . ' ' . $p['ap_last'], ENT_QUOTES) ?><br>
                      <?= formatDate($p['approved_at'], 'd M Y H:i') ?>
                    </div>
                  <?php endif; ?>
                  <?php if ($p['notes']): ?>
                    <div class="text-muted" style="font-size:.7rem;font-style:italic">
                      "<?= htmlspecialchars($p['notes'], ENT_QUOTES) ?>"
                    </div>
                  <?php endif; ?>
                </td>
                <td class="text-muted small"><?= formatDate($p['created_at'], 'd M Y H:i') ?></td>
                <td>
                  <?php if ($p['status'] === 'pending'): ?>
                    <form method="POST" class="d-inline">
                      <?= csrfField() ?>
                      <input type="hidden" name="action"     value="approve">
                      <input type="hidden" name="payment_id" value="<?= $p['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-success"
                              data-confirm="Approve this payment?">
                        <i class="bi bi-check-lg"></i> Approve
                      </button>
                    </form>
                    <button type="button" class="btn btn-sm btn-danger ms-1"
                            data-bs-toggle="modal" data-bs-target="#rejectModal"
                            data-payment-id="<?= $p['id'] ?>">
                      <i class="bi bi-x-lg"></i> Reject
                    </button>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="8" class="text-center text-muted py-4">No records found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ── Reject Modal ────────────────────────────────────── -->
<div class="modal fade" id="rejectModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action"     value="reject">
        <input type="hidden" name="payment_id" id="rejectPaymentId" value="">
        <div class="modal-header">
          <h5 class="modal-title text-danger"><i class="bi bi-x-circle me-2"></i>Reject Payment</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="form-label fw-semibold">Reason (optional — sent to member)</label>
          <textarea name="notes" class="form-control" rows="3"
                    placeholder="e.g. Receipt is unclear, incorrect amount..."></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">Reject</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('rejectModal').addEventListener('show.bs.modal', function (e) {
  document.getElementById('rejectPaymentId').value = e.relatedTarget.dataset.paymentId;
});
</script>

<?php require_once __DIR__ . '/includes/fin_footer.php'; ?>
