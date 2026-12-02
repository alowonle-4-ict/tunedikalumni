<?php
require_once dirname(__DIR__) . '/config/app.php';

$pageTitle = 'Election Results — NEC';
$activeNav = 'results';

require_once __DIR__ . '/includes/nec_header.php';
require_once ROOT_PATH . '/includes/mailer.php';

$db = getDB();

// ── POST: trigger winner notification ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf($_POST['csrf_token'] ?? '');
    $posId = (int)($_POST['position_id'] ?? 0);

    if ($posId > 0) {
        $pos = getPositionById($posId);
        if ($pos && electionState($pos) === 'ended' && !$pos['winner_notified']) {
            $results = getPositionResults($posId);
            if (!empty($results)) {
                $winner = $results[0]; // highest vote_count
                // Only notify if there is a clear winner (at least 1 vote)
                if ((int)$winner['vote_count'] > 0) {
                    // Fetch full user row for email
                    $userStmt = $db->prepare('SELECT * FROM users WHERE id IN (
                        SELECT user_id FROM election_applications WHERE id = :aid LIMIT 1
                    )');
                    $userStmt->execute([':aid' => $winner['application_id']]);
                    $winnerUser = $userStmt->fetch();
                    if ($winnerUser) {
                        sendElectionWinnerEmail($winnerUser, $pos['title']);
                    }
                }
                $db->prepare('UPDATE election_positions SET winner_notified = 1 WHERE id = :id')
                   ->execute([':id' => $posId]);
                setFlash('success', 'Winner notification sent and results finalised.');
            }
        } else {
            setFlash('warning', 'Cannot notify winner: position not ended or already notified.');
        }
    }
    header('Location: results.php');
    exit;
}

$positions = getAllPositions();
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill me-2"></i>Election Results</h4>
</div>

<?= renderFlash() ?>

<?php if (empty($positions)): ?>
  <div class="card">
    <div class="card-body text-center py-5 text-muted">
      <i class="bi bi-inbox fs-1"></i>
      <p class="mt-3 mb-0">No positions created yet.</p>
    </div>
  </div>
<?php else: ?>

<?php foreach ($positions as $pos):
  $state   = electionState($pos);
  $meta    = electionStateMeta($state);
  $results = getPositionResults((int)$pos['id']);
  $totalVotes = array_sum(array_column($results, 'vote_count'));
?>
<div class="card mb-4">
  <div class="card-header bg-white py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h6 class="fw-bold mb-1">
          <?php if ($state === 'ended' && !empty($results) && (int)$results[0]['vote_count'] > 0): ?>
            <i class="bi bi-trophy-fill text-warning me-2"></i>
          <?php else: ?>
            <i class="bi bi-bar-chart-fill text-primary me-2"></i>
          <?php endif; ?>
          <?= htmlspecialchars($pos['title'], ENT_QUOTES) ?>
        </h6>
        <div class="d-flex gap-2 align-items-center flex-wrap">
          <span class="badge bg-<?= $meta['badge'] ?>">
            <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
          </span>
          <span class="small text-muted">
            <i class="bi bi-people me-1"></i><?= count($results) ?> candidate(s) &middot;
            <i class="bi bi-hand-index me-1 ms-1"></i><?= number_format($totalVotes) ?> vote(s)
          </span>
          <span class="small text-muted">
            Voting: <?= date('d M Y', strtotime($pos['voting_start'])) ?> —
            <?= date('d M Y', strtotime($pos['voting_end'])) ?>
          </span>
        </div>
      </div>
      <?php if ($state === 'ended' && !$pos['winner_notified'] && !empty($results) && (int)$results[0]['vote_count'] > 0): ?>
        <form method="post" onsubmit="return confirm('Send congratulatory email to the winner?')">
          <?= csrfField() ?>
          <input type="hidden" name="position_id" value="<?= $pos['id'] ?>">
          <button type="submit" class="btn btn-sm btn-warning fw-semibold">
            <i class="bi bi-envelope-fill me-1"></i>Notify Winner
          </button>
        </form>
      <?php elseif ($state === 'ended' && $pos['winner_notified']): ?>
        <span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>Winner Notified</span>
      <?php endif; ?>

      <?php if (in_array($state, ['voting_open'])): ?>
        <span class="badge bg-info text-dark">
          <i class="bi bi-broadcast me-1"></i>Live
        </span>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($results)): ?>
    <div class="card-body text-center text-muted py-4">
      <i class="bi bi-person-x fs-2"></i>
      <p class="small mt-2 mb-0">No approved candidates for this position.</p>
    </div>
  <?php else: ?>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-custom mb-0 align-middle" id="results-table-<?= $pos['id'] ?>">
        <thead>
          <tr>
            <th style="width:40px">#</th>
            <th>Candidate</th>
            <th>Membership ID</th>
            <th>State</th>
            <th>Votes</th>
            <th style="width:220px">Share</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($results as $idx => $r):
            $pct     = $totalVotes > 0 ? round(($r['vote_count'] / $totalVotes) * 100, 1) : 0;
            $isFirst = $idx === 0 && $state === 'ended' && (int)$r['vote_count'] > 0;
          ?>
          <tr class="<?= $isFirst ? 'table-warning' : '' ?>">
            <td class="fw-bold text-muted"><?= $idx + 1 ?></td>
            <td>
              <div class="fw-semibold small d-flex align-items-center gap-2">
                <?php if ($isFirst): ?>
                  <i class="bi bi-trophy-fill text-warning"></i>
                <?php endif; ?>
                <?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name'], ENT_QUOTES) ?>
              </div>
            </td>
            <td class="small text-muted">
              <?= $r['membership_id'] ? htmlspecialchars($r['membership_id'], ENT_QUOTES) : '<em>N/A</em>' ?>
            </td>
            <td class="small text-muted">
              <?= $r['state'] ? htmlspecialchars($r['state'], ENT_QUOTES) : '—' ?>
            </td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <span class="fw-bold candidate-votes" data-app="<?= $r['application_id'] ?>">
                  <?= number_format((int)$r['vote_count']) ?>
                </span>
                <div class="progress flex-grow-1" style="height:8px;min-width:60px">
                  <div class="progress-bar <?= $isFirst ? 'bg-warning' : 'bg-primary' ?> vote-bar"
                       data-app="<?= $r['application_id'] ?>"
                       style="width:<?= $pct ?>%"></div>
                </div>
                <span class="text-muted small vote-pct" data-app="<?= $r['application_id'] ?>">
                  <?= $pct ?>%
                </span>
              </div>
            </td>
            <td>
              <div class="progress" style="height:6px">
                <div class="progress-bar bg-success" style="width:<?= $pct ?>%"></div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if (in_array($state, ['voting_open', 'candidates_announced'])): ?>
  <div class="card-footer bg-light border-top-0 py-2">
    <small class="text-muted">
      <i class="bi bi-arrow-repeat me-1"></i>Results update every 15 seconds.
    </small>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<?php endif; ?>

<script>
// Live polling for open positions
(function() {
  // Collect position IDs that are actively voting
  var livePositions = <?php
    $liveIds = [];
    foreach ($positions as $p) {
        if (electionState($p) === 'voting_open') {
            $liveIds[] = (int)$p['id'];
        }
    }
    echo json_encode($liveIds);
  ?>;

  if (!livePositions.length) return;

  function refreshResults() {
    livePositions.forEach(function(posId) {
      fetch('<?= BASE_URL ?>/api/election_results.php?position_id=' + posId)
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (!data.candidates) return;
          var total = data.total_votes || 0;
          data.candidates.forEach(function(c) {
            var pct   = total > 0 ? Math.round((c.vote_count / total) * 1000) / 10 : 0;
            var cells = document.querySelectorAll('[data-app="' + c.application_id + '"]');
            cells.forEach(function(el) {
              if (el.classList.contains('candidate-votes')) el.textContent = c.vote_count;
              if (el.classList.contains('vote-bar'))       el.style.width = pct + '%';
              if (el.classList.contains('vote-pct'))       el.textContent = pct + '%';
            });
          });
        })
        .catch(function() {});
    });
  }

  setInterval(refreshResults, 15000);
})();
</script>

<?php require_once __DIR__ . '/includes/nec_footer.php'; ?>
