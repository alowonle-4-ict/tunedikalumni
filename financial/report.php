<?php
require_once dirname(__DIR__) . '/config/app.php';

$pageTitle = 'Financial Reports';
$activeNav = 'report';

require_once __DIR__ . '/includes/fin_header.php';

$db = getDB();

// Date range filter
$fromDate = $_GET['from'] ?? date('Y-m-01');
$toDate   = $_GET['to']   ?? date('Y-m-d');

// Revenue summary
$summary = $db->prepare(
    'SELECT
       COUNT(*) as total_txns,
       COALESCE(SUM(CASE WHEN status="success" THEN amount ELSE 0 END), 0) as total_revenue,
       COALESCE(SUM(CASE WHEN status="success" AND method="paystack" THEN amount ELSE 0 END), 0) as online_revenue,
       COALESCE(SUM(CASE WHEN status="success" AND method="offline" THEN amount ELSE 0 END), 0) as offline_revenue,
       COUNT(CASE WHEN status="pending" AND method="offline" THEN 1 END) as pending_count,
       COUNT(CASE WHEN status="rejected" THEN 1 END) as rejected_count
     FROM payments
     WHERE DATE(created_at) BETWEEN :from AND :to'
);
$summary->execute([':from' => $fromDate, ':to' => $toDate]);
$s = $summary->fetch();

// Monthly breakdown (all time)
$monthly = $db->query(
    'SELECT DATE_FORMAT(created_at, "%Y-%m") as month,
            SUM(CASE WHEN status="success" THEN amount ELSE 0 END) as revenue,
            COUNT(CASE WHEN status="success" THEN 1 END) as txns
     FROM payments
     GROUP BY month
     ORDER BY month DESC
     LIMIT 12'
)->fetchAll();

// Detailed list for date range
$details = $db->prepare(
    'SELECT p.*, u.first_name, u.last_name, u.email, m.membership_id
     FROM payments p
     JOIN users u ON u.id = p.user_id
     LEFT JOIN memberships m ON m.user_id = p.user_id
     WHERE DATE(p.created_at) BETWEEN :from AND :to
     ORDER BY p.created_at DESC'
);
$details->execute([':from' => $fromDate, ':to' => $toDate]);
$details = $details->fetchAll();
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill me-2"></i>Financial Reports</h4>
  <div class="d-flex gap-2 flex-wrap">
    <a href="export.php?type=payments&from=<?= urlencode($fromDate) ?>&to=<?= urlencode($toDate) ?>"
       class="btn btn-success btn-sm">
      <i class="bi bi-file-earmark-excel me-1"></i>Export Payments
    </a>
    <a href="export.php?type=members"
       class="btn btn-outline-success btn-sm">
      <i class="bi bi-file-earmark-excel me-1"></i>Export Members
    </a>
    <a href="export.php?type=donations&from=<?= urlencode($fromDate) ?>&to=<?= urlencode($toDate) ?>"
       class="btn btn-outline-success btn-sm">
      <i class="bi bi-file-earmark-excel me-1"></i>Export Donations
    </a>
  </div>
</div>

<!-- ── Date Filter ────────────────────────────────────── -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-sm-4">
        <label class="form-label small fw-semibold">From Date</label>
        <input type="date" name="from" class="form-control form-control-sm"
               value="<?= htmlspecialchars($fromDate, ENT_QUOTES) ?>">
      </div>
      <div class="col-sm-4">
        <label class="form-label small fw-semibold">To Date</label>
        <input type="date" name="to" class="form-control form-control-sm"
               value="<?= htmlspecialchars($toDate, ENT_QUOTES) ?>">
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="?" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- ── Summary Cards ──────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card success">
      <div class="stat-icon green"><i class="bi bi-currency-exchange"></i></div>
      <div>
        <div class="stat-label">Total Revenue</div>
        <div class="fw-bold" style="font-size:1.1rem"><?= formatCurrency((float)$s['total_revenue']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-credit-card"></i></div>
      <div>
        <div class="stat-label">Online Revenue</div>
        <div class="fw-bold"><?= formatCurrency((float)$s['online_revenue']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card accent">
      <div class="stat-icon orange"><i class="bi bi-bank"></i></div>
      <div>
        <div class="stat-label">Offline Revenue</div>
        <div class="fw-bold"><?= formatCurrency((float)$s['offline_revenue']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card danger">
      <div class="stat-icon red"><i class="bi bi-hourglass"></i></div>
      <div>
        <div class="stat-label">Pending / Rejected</div>
        <div class="fw-bold"><?= (int)$s['pending_count'] ?> / <?= (int)$s['rejected_count'] ?></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">

  <!-- ── Monthly Breakdown ───────────────────────────── -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-calendar3 me-2"></i>Monthly Breakdown</h6>
      </div>
      <div class="card-body p-0">
        <table class="table table-sm mb-0">
          <thead class="table-light">
            <tr><th class="ps-3">Month</th><th>Revenue</th><th>Transactions</th></tr>
          </thead>
          <tbody>
            <?php foreach ($monthly as $m): ?>
              <tr>
                <td class="ps-3 small fw-semibold"><?= htmlspecialchars($m['month'], ENT_QUOTES) ?></td>
                <td class="small"><?= formatCurrency((float)$m['revenue']) ?></td>
                <td class="small"><?= (int)$m['txns'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ── Detailed Transactions ───────────────────────── -->
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-list-ul me-2"></i>Transactions (<?= count($details) ?>)</h6>
      </div>
      <div class="card-body p-0" style="max-height:450px;overflow-y:auto">
        <table class="table table-custom mb-0">
          <thead>
            <tr><th>Member</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr>
          </thead>
          <tbody>
            <?php if ($details): ?>
              <?php foreach ($details as $p): ?>
                <tr>
                  <td>
                    <div class="small fw-semibold"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name'], ENT_QUOTES) ?></div>
                    <?php if ($p['membership_id']): ?>
                      <code style="font-size:.7rem"><?= htmlspecialchars($p['membership_id'], ENT_QUOTES) ?></code>
                    <?php endif; ?>
                  </td>
                  <td class="small fw-semibold"><?= formatCurrency((float)$p['amount']) ?></td>
                  <td><span class="badge bg-light text-dark small text-capitalize"><?= $p['method'] ?></span></td>
                  <td><span class="status-badge badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                  <td class="text-muted small"><?= formatDate($p['created_at'], 'd M Y') ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr><td colspan="5" class="text-center text-muted py-4">No transactions in this period.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/includes/fin_footer.php'; ?>
