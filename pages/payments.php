<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$userId = (int)currentUserId();

$db   = getDB();
$stmt = $db->prepare(
    'SELECT * FROM payments WHERE user_id = :uid ORDER BY created_at DESC'
);
$stmt->execute([':uid' => $userId]);
$payments = $stmt->fetchAll();

$pageTitle = 'Payment History';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-4">
  <div class="mb-4">
    <a href="<?= BASE_URL ?>/pages/dashboard.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
  </div>

  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <h2 class="fw-bold mb-0"><i class="bi bi-receipt me-2" style="color:var(--primary)"></i>Payment History</h2>
    <a href="<?= BASE_URL ?>/pages/payment.php" class="btn btn-primary btn-sm">
      <i class="bi bi-plus-lg me-1"></i> New Payment
    </a>
  </div>

  <?= renderFlash() ?>

  <div class="card">
    <div class="card-body p-0">
      <?php if ($payments): ?>
        <div class="table-responsive">
          <table class="table table-custom mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>Date</th>
                <th>Reference</th>
                <th>Amount</th>
                <th>Method</th>
                <th>Status</th>
                <th>Receipt</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($payments as $i => $p): ?>
                <tr>
                  <td class="text-muted small"><?= $i + 1 ?></td>
                  <td class="small"><?= formatDate($p['created_at'], 'd M Y H:i') ?></td>
                  <td><code class="small"><?= htmlspecialchars($p['reference'] ?? '', ENT_QUOTES) ?></code></td>
                  <td class="fw-semibold"><?= formatCurrency((float)$p['amount']) ?></td>
                  <td><span class="badge bg-light text-dark text-capitalize"><?= htmlspecialchars($p['method'], ENT_QUOTES) ?></span></td>
                  <td>
                    <span class="status-badge badge-<?= htmlspecialchars($p['status'], ENT_QUOTES) ?>">
                      <?= ucfirst($p['status']) ?>
                    </span>
                  </td>
                  <td>
                    <?php if ($p['status'] === 'success'): ?>
                      <a href="<?= BASE_URL ?>/pages/receipt.php?id=<?= (int)$p['id'] ?>"
                         target="_blank" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-receipt me-1"></i>View
                      </a>
                    <?php elseif ($p['receipt_file']): ?>
                      <?php $ext = strtolower(pathinfo($p['receipt_file'], PATHINFO_EXTENSION)); ?>
                      <?php if ($ext === 'pdf'): ?>
                        <a href="<?= BASE_URL ?>/assets/uploads/receipts/<?= urlencode($p['receipt_file']) ?>"
                           target="_blank" class="btn btn-sm btn-outline-secondary">
                          <i class="bi bi-file-earmark-pdf"></i> PDF
                        </a>
                      <?php else: ?>
                        <a href="<?= BASE_URL ?>/assets/uploads/receipts/<?= urlencode($p['receipt_file']) ?>"
                           target="_blank">
                          <img src="<?= BASE_URL ?>/assets/uploads/receipts/<?= urlencode($p['receipt_file']) ?>"
                               class="receipt-thumb" alt="Receipt">
                        </a>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-muted small">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="text-center py-5 text-muted">
          <i class="bi bi-inbox fs-1"></i>
          <p class="mt-2">No payment records yet.</p>
          <a href="<?= BASE_URL ?>/pages/payment.php" class="btn btn-primary btn-sm">Make Payment</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
