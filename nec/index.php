<?php
require_once dirname(__DIR__) . '/config/app.php';

$pageTitle = 'NEC Dashboard';
$activeNav = 'dashboard';

require_once __DIR__ . '/includes/nec_header.php';

$db = getDB();

$positions      = getAllPositions();
$totalPositions = count($positions);

$openApps    = 0;
$votingOpen  = 0;
$totalVotes  = 0;
$ended       = 0;

foreach ($positions as $p) {
    $state = electionState($p);
    if ($state === 'applications_open') $openApps++;
    if ($state === 'voting_open')        $votingOpen++;
    if ($state === 'ended')              $ended++;
    $totalVotes += (int)$p['total_votes'];
}

$pendingApps = $db->query(
    'SELECT COUNT(*) FROM election_applications WHERE status = "pending"'
)->fetchColumn();
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-ballot-fill me-2"></i>NEC Dashboard</h4>
  <a href="positions.php" class="btn btn-primary btn-sm">
    <i class="bi bi-plus-lg me-1"></i>New Position
  </a>
</div>

<?= renderFlash() ?>

<!-- ── Stats ─────────────────────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-list-columns-reverse"></i></div>
      <div>
        <div class="stat-label">Total Positions</div>
        <div class="stat-value"><?= $totalPositions ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card accent">
      <div class="stat-icon orange"><i class="bi bi-person-raised-hand"></i></div>
      <div>
        <div class="stat-label">Pending Applications</div>
        <div class="stat-value"><?= number_format((int)$pendingApps) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card success">
      <div class="stat-icon green"><i class="bi bi-ballot-fill"></i></div>
      <div>
        <div class="stat-label">Voting Open</div>
        <div class="stat-value"><?= $votingOpen ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card danger">
      <div class="stat-icon red"><i class="bi bi-hand-index-fill"></i></div>
      <div>
        <div class="stat-label">Total Votes Cast</div>
        <div class="stat-value"><?= number_format($totalVotes) ?></div>
      </div>
    </div>
  </div>
</div>

<?php if ((int)$pendingApps > 0): ?>
  <div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
    <div>
      <strong><?= (int)$pendingApps ?> application(s)</strong> are awaiting review.
      <a href="applications.php" class="alert-link ms-1">Review now →</a>
    </div>
  </div>
<?php endif; ?>

<!-- ── Positions Overview ─────────────────────────────────────── -->
<div class="card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <h6 class="fw-bold mb-0"><i class="bi bi-list-ul me-2"></i>All Positions</h6>
    <a href="positions.php" class="btn btn-sm btn-outline-primary">Manage</a>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-custom mb-0">
        <thead>
          <tr>
            <th>Position</th>
            <th>State</th>
            <th>Applicants</th>
            <th>Candidates</th>
            <th>Votes</th>
            <th>Voting Period</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($positions): ?>
            <?php foreach ($positions as $p):
              $state = electionState($p);
              $meta  = electionStateMeta($state);
            ?>
              <tr>
                <td class="fw-semibold small"><?= htmlspecialchars($p['title'], ENT_QUOTES) ?></td>
                <td>
                  <span class="badge bg-<?= $meta['badge'] ?>">
                    <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
                  </span>
                </td>
                <td class="text-center"><?= (int)$p['total_applicants'] ?></td>
                <td class="text-center"><?= (int)$p['approved_candidates'] ?></td>
                <td class="text-center fw-semibold"><?= number_format((int)$p['total_votes']) ?></td>
                <td class="text-muted small">
                  <?= formatDate($p['voting_start'], 'd M Y') ?> —
                  <?= formatDate($p['voting_end'],   'd M Y') ?>
                </td>
                <td>
                  <a href="applications.php?position_id=<?= $p['id'] ?>"
                     class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-eye me-1"></i>Review
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" class="text-center text-muted py-5">
                <i class="bi bi-inbox fs-2"></i>
                <p class="small mt-2 mb-0">No positions created yet.</p>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/nec_footer.php'; ?>
