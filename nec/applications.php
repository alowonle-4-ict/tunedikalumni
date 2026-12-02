<?php
require_once dirname(__DIR__) . '/config/app.php';

$pageTitle = 'Applications — NEC';
$activeNav = 'applications';

require_once __DIR__ . '/includes/nec_header.php';

$db = getDB();

// ── Filter by position ────────────────────────────────────────────────────
$filterPositionId = isset($_GET['position_id']) ? (int)$_GET['position_id'] : 0;

// ── CSRF + POST actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf($_POST['csrf_token'] ?? '');

    $action = $_POST['action'] ?? '';
    $appId  = (int)($_POST['application_id'] ?? 0);

    if (in_array($action, ['approve', 'reject']) && $appId > 0) {
        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        $notes     = trim($_POST['reviewer_notes'] ?? '');
        $stmt = $db->prepare(
            'UPDATE election_applications
             SET status = :s, reviewer_notes = :n, reviewed_by = :rb, reviewed_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            ':s'  => $newStatus,
            ':n'  => $notes ?: null,
            ':rb' => $_SESSION['user_id'],
            ':id' => $appId,
        ]);

        // If approving, check membership is still active
        if ($newStatus === 'approved') {
            $app = $db->prepare(
                'SELECT ea.user_id, ea.position_id
                 FROM election_applications ea WHERE ea.id = :id LIMIT 1'
            );
            $app->execute([':id' => $appId]);
            $appRow = $app->fetch();
            if ($appRow && !isActiveMember((int)$appRow['user_id'])) {
                // Revert — applicant is not active
                $db->prepare(
                    'UPDATE election_applications
                     SET status = "pending", reviewer_notes = :n, reviewed_by = NULL, reviewed_at = NULL
                     WHERE id = :id'
                )->execute([':n' => 'Auto-reverted: applicant is not an active member.', ':id' => $appId]);
                setFlash('danger', 'Applicant is not an active member. Approval reverted.');
                header('Location: applications.php' . ($filterPositionId ? "?position_id={$filterPositionId}" : ''));
                exit;
            }
        }

        $label = $newStatus === 'approved' ? 'approved' : 'rejected';
        setFlash('success', "Application #{$appId} has been {$label}.");
    }

    header('Location: applications.php' . ($filterPositionId ? "?position_id={$filterPositionId}" : ''));
    exit;
}

// ── Fetch positions for filter dropdown ───────────────────────────────────
$allPositions = getAllPositions();

// ── Fetch applications ────────────────────────────────────────────────────
$sql = '
    SELECT ea.id, ea.status, ea.manifesto, ea.reviewer_notes, ea.created_at, ea.reviewed_at,
           ea.position_id,
           ep.title AS position_title, ep.application_end, ep.voting_start,
           ep.candidates_published,
           u.id AS user_id, u.first_name, u.last_name, u.email, u.phone,
           u.department, u.graduation_year, u.state, u.country,
           m.membership_id,
           rev.first_name AS rev_first, rev.last_name AS rev_last
    FROM election_applications ea
    JOIN election_positions ep ON ep.id = ea.position_id
    JOIN users u ON u.id = ea.user_id
    LEFT JOIN memberships m ON m.user_id = ea.user_id
    LEFT JOIN users rev ON rev.id = ea.reviewed_by
';
if ($filterPositionId) {
    $sql .= ' WHERE ea.position_id = :pid ORDER BY ea.created_at DESC';
    $stmt = $db->prepare($sql);
    $stmt->execute([':pid' => $filterPositionId]);
} else {
    $sql .= ' ORDER BY ea.created_at DESC';
    $stmt = $db->query($sql);
}
$applications = $stmt->fetchAll();

// Group by position for display
$byPosition = [];
foreach ($applications as $a) {
    $byPosition[$a['position_id']][] = $a;
}
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-person-check-fill me-2"></i>Applications Review</h4>
  <div class="d-flex gap-2 align-items-center flex-wrap">
    <form method="get" class="d-flex gap-2 align-items-center">
      <select name="position_id" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">All Positions</option>
        <?php foreach ($allPositions as $pos): ?>
          <option value="<?= $pos['id'] ?>" <?= $filterPositionId === (int)$pos['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($pos['title'], ENT_QUOTES) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
</div>

<?= renderFlash() ?>

<?php if (empty($applications)): ?>
  <div class="card">
    <div class="card-body text-center py-5 text-muted">
      <i class="bi bi-inbox fs-1"></i>
      <p class="mt-3 mb-0">No applications found<?= $filterPositionId ? ' for this position' : '' ?>.</p>
    </div>
  </div>
<?php else: ?>

<?php
// If filtering by one position, flat list; otherwise grouped
if ($filterPositionId && isset($byPosition[$filterPositionId])) {
    $groups = [$filterPositionId => $byPosition[$filterPositionId]];
} else {
    $groups = $byPosition;
}
?>

<?php
// Build a quick lookup of full position data
$posById = [];
foreach ($allPositions as $p) { $posById[$p['id']] = $p; }
?>
<?php foreach ($groups as $posId => $apps):
  $firstApp = $apps[0];
  $posTitle = $firstApp['position_title'];
  // Use full position row if available for accurate state
  $fullPos  = $posById[$posId] ?? null;
  $posState = $fullPos ? electionState($fullPos) : 'under_review';

  $pending  = array_filter($apps, fn($a) => $a['status'] === 'pending');
  $approved = array_filter($apps, fn($a) => $a['status'] === 'approved');
  $rejected = array_filter($apps, fn($a) => $a['status'] === 'rejected');
?>
<div class="card mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h6 class="fw-bold mb-0">
        <i class="bi bi-list-columns-reverse me-2 text-primary"></i>
        <?= htmlspecialchars($posTitle, ENT_QUOTES) ?>
      </h6>
      <small class="text-muted">
        <?= count($apps) ?> application(s) &middot;
        <span class="text-success fw-semibold"><?= count($approved) ?> approved</span> &middot;
        <span class="text-danger"><?= count($rejected) ?> rejected</span> &middot;
        <span class="text-warning"><?= count($pending) ?> pending</span>
      </small>
    </div>
    <a href="applications.php?position_id=<?= $posId ?>"
       class="btn btn-sm btn-outline-primary <?= $filterPositionId === $posId ? 'd-none' : '' ?>">
      Filter this position
    </a>
  </div>

  <div class="table-responsive">
    <table class="table table-custom mb-0 align-middle">
      <thead>
        <tr>
          <th>Applicant</th>
          <th>Membership</th>
          <th>Details</th>
          <th>Applied</th>
          <th>Status</th>
          <th>Reviewer</th>
          <th class="text-center">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($apps as $a): ?>
          <tr class="<?= $a['status'] === 'rejected' ? 'table-light text-muted' : '' ?>">
            <td>
              <div class="fw-semibold small">
                <?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>
              </div>
              <div class="text-muted" style="font-size:.75rem"><?= htmlspecialchars($a['email'], ENT_QUOTES) ?></div>
              <?php if ($a['phone']): ?>
                <div class="text-muted" style="font-size:.75rem"><?= htmlspecialchars($a['phone'], ENT_QUOTES) ?></div>
              <?php endif; ?>
            </td>
            <td class="small text-muted">
              <?= $a['membership_id'] ? htmlspecialchars($a['membership_id'], ENT_QUOTES) : '<em>N/A</em>' ?>
            </td>
            <td class="small text-muted">
              <?= $a['department'] ? htmlspecialchars($a['department'], ENT_QUOTES) : '' ?>
              <?php if ($a['graduation_year']): ?>
                <span class="badge bg-light text-dark border ms-1"><?= (int)$a['graduation_year'] ?></span>
              <?php endif; ?>
              <?php if ($a['state']): ?>
                <div><?= htmlspecialchars($a['state'], ENT_QUOTES) ?></div>
              <?php endif; ?>
            </td>
            <td class="small text-muted text-nowrap">
              <?= date('d M Y', strtotime($a['created_at'])) ?>
            </td>
            <td>
              <?php
                $badgeMap = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
                $iconMap  = ['pending' => 'bi-hourglass-split', 'approved' => 'bi-check-circle-fill', 'rejected' => 'bi-x-circle-fill'];
              ?>
              <span class="badge bg-<?= $badgeMap[$a['status']] ?>">
                <i class="bi <?= $iconMap[$a['status']] ?> me-1"></i><?= ucfirst($a['status']) ?>
              </span>
              <?php if ($a['reviewer_notes']): ?>
                <div class="small text-muted mt-1" style="max-width:160px;font-size:.7rem">
                  <?= htmlspecialchars($a['reviewer_notes'], ENT_QUOTES) ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="small text-muted">
              <?php if ($a['rev_first']): ?>
                <?= htmlspecialchars($a['rev_first'] . ' ' . $a['rev_last'], ENT_QUOTES) ?>
                <div style="font-size:.7rem"><?= $a['reviewed_at'] ? date('d M Y', strtotime($a['reviewed_at'])) : '' ?></div>
              <?php else: ?>
                <em>—</em>
              <?php endif; ?>
            </td>
            <td class="text-center">
              <button class="btn btn-sm btn-outline-info"
                      data-bs-toggle="modal" data-bs-target="#manifestoModal"
                      data-name="<?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>"
                      data-manifesto="<?= htmlspecialchars($a['manifesto'] ?? '', ENT_QUOTES) ?>">
                <i class="bi bi-file-text me-1"></i>View
              </button>
              <?php if ($a['status'] === 'pending'): ?>
                <button class="btn btn-sm btn-success ms-1"
                        data-bs-toggle="modal" data-bs-target="#reviewModal"
                        data-app-id="<?= $a['id'] ?>"
                        data-action="approve"
                        data-name="<?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>">
                  <i class="bi bi-check-lg"></i>
                </button>
                <button class="btn btn-sm btn-danger ms-1"
                        data-bs-toggle="modal" data-bs-target="#reviewModal"
                        data-app-id="<?= $a['id'] ?>"
                        data-action="reject"
                        data-name="<?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>">
                  <i class="bi bi-x-lg"></i>
                </button>
              <?php elseif ($a['status'] === 'approved'): ?>
                <button class="btn btn-sm btn-outline-danger ms-1"
                        data-bs-toggle="modal" data-bs-target="#reviewModal"
                        data-app-id="<?= $a['id'] ?>"
                        data-action="reject"
                        data-name="<?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>">
                  <i class="bi bi-x-lg me-1"></i>Reject
                </button>
              <?php elseif ($a['status'] === 'rejected'): ?>
                <button class="btn btn-sm btn-outline-success ms-1"
                        data-bs-toggle="modal" data-bs-target="#reviewModal"
                        data-app-id="<?= $a['id'] ?>"
                        data-action="approve"
                        data-name="<?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>">
                  <i class="bi bi-arrow-counterclockwise me-1"></i>Re-approve
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endforeach; ?>

<?php endif; ?>

<!-- ── Manifesto Modal ─────────────────────────────────────────────────── -->
<div class="modal fade" id="manifestoModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-file-text me-2"></i><span id="mName"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <h6 class="text-muted mb-2 small text-uppercase fw-semibold">Manifesto / Statement</h6>
        <div id="mText" class="bg-light rounded p-3" style="white-space:pre-wrap;font-size:.95rem;min-height:120px"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- ── Approve / Reject Modal ─────────────────────────────────────────── -->
<div class="modal fade" id="reviewModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="application_id" id="rev-app-id">
        <input type="hidden" name="action" id="rev-action">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="rev-title">Review Application</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="mb-3">You are about to <strong id="rev-action-label"></strong> the application of
             <strong id="rev-name"></strong>.</p>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Reviewer Notes <span class="text-muted">(optional)</span></label>
            <textarea name="reviewer_notes" class="form-control" rows="3"
                      placeholder="Add a note visible to the NEC team (not sent to applicant)..."></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn" id="rev-submit-btn">Confirm</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Manifesto modal
document.getElementById('manifestoModal').addEventListener('show.bs.modal', function(e) {
  var btn = e.relatedTarget;
  document.getElementById('mName').textContent    = btn.dataset.name;
  document.getElementById('mText').textContent    = btn.dataset.manifesto || '(No manifesto provided)';
});

// Review modal
document.getElementById('reviewModal').addEventListener('show.bs.modal', function(e) {
  var btn    = e.relatedTarget;
  var action = btn.dataset.action;
  var name   = btn.dataset.name;
  var appId  = btn.dataset.appId;

  document.getElementById('rev-app-id').value          = appId;
  document.getElementById('rev-action').value          = action;
  document.getElementById('rev-name').textContent      = name;
  document.getElementById('rev-action-label').textContent = action === 'approve' ? 'approve' : 'reject';

  var btn2 = document.getElementById('rev-submit-btn');
  if (action === 'approve') {
    btn2.textContent  = 'Approve';
    btn2.className    = 'btn btn-success';
    document.getElementById('rev-title').textContent = 'Approve Application';
  } else {
    btn2.textContent  = 'Reject';
    btn2.className    = 'btn btn-danger';
    document.getElementById('rev-title').textContent = 'Reject Application';
  }
});
</script>

<?php require_once __DIR__ . '/includes/nec_footer.php'; ?>
