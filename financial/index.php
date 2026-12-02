<?php
require_once dirname(__DIR__) . '/config/app.php';

$pageTitle = 'Finance Dashboard';
$activeNav = 'dashboard';

require_once __DIR__ . '/includes/fin_header.php';

$db = getDB();

$totalCollected = $db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='success'")->fetchColumn();
$pendingCount   = $db->query("SELECT COUNT(*) FROM payments WHERE status='pending' AND method='offline'")->fetchColumn();
$onlineCount    = $db->query("SELECT COUNT(*) FROM payments WHERE status='success' AND method='paystack'")->fetchColumn();
$offlineCount   = $db->query("SELECT COUNT(*) FROM payments WHERE status='success' AND method='offline'")->fetchColumn();

$recentPayments = $db->query(
    'SELECT p.*, u.first_name, u.last_name FROM payments p
     JOIN users u ON u.id = p.user_id
     ORDER BY p.created_at DESC LIMIT 10'
)->fetchAll();
?>

<h4 class="fw-bold mb-4"><i class="bi bi-speedometer2 me-2"></i>Finance Dashboard</h4>

<?php if ($pendingCount): ?>
  <div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-exclamation-triangle-fill"></i>
    <strong><?= $pendingCount ?> receipt(s)</strong> awaiting verification.
    <a href="<?= BASE_URL ?>/financial/payments.php?filter=pending" class="alert-link ms-1">Review →</a>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card success">
      <div class="stat-icon green"><i class="bi bi-currency-exchange"></i></div>
      <div>
        <div class="stat-label">Total Collected</div>
        <div class="stat-value" style="font-size:1.3rem"><?= formatCurrency((float)$totalCollected) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card accent">
      <div class="stat-icon orange"><i class="bi bi-hourglass-split"></i></div>
      <div>
        <div class="stat-label">Pending Approvals</div>
        <div class="stat-value"><?= (int)$pendingCount ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-credit-card"></i></div>
      <div>
        <div class="stat-label">Online (Paystack)</div>
        <div class="stat-value"><?= (int)$onlineCount ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-bank"></i></div>
      <div>
        <div class="stat-label">Offline (Bank)</div>
        <div class="stat-value"><?= (int)$offlineCount ?></div>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
    <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2"></i>Recent Transactions</h6>
    <a href="<?= BASE_URL ?>/financial/payments.php" class="btn btn-sm btn-outline-primary">View All</a>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-custom mb-0">
        <thead>
          <tr><th>Member</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr>
        </thead>
        <tbody>
          <?php foreach ($recentPayments as $p): ?>
            <tr>
              <td class="fw-semibold small"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name'], ENT_QUOTES) ?></td>
              <td><?= formatCurrency((float)$p['amount']) ?></td>
              <td><span class="badge bg-light text-dark text-capitalize"><?= htmlspecialchars($p['method'], ENT_QUOTES) ?></span></td>
              <td><span class="status-badge badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
              <td class="text-muted small"><?= formatDate($p['created_at'], 'd M Y') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/fin_footer.php'; ?>
