<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/election_functions.php';

$pageTitle = 'Elections';
$user      = currentUser();
$userId    = (int)$user['id'];

require_once ROOT_PATH . '/includes/header.php';

$positions        = getAllPositions();
$isMember         = isActiveMember($userId);
$allowUnpaidApply = getSetting('allow_unpaid_election_apply', '0') === '1';
$allowUnpaidVote  = getSetting('allow_unpaid_vote',           '0') === '1';
$canApply         = $isMember || $allowUnpaidApply;
$canVote          = $isMember || $allowUnpaidVote;
$membershipMsg    = '';
if (!$isMember) {
    if ($allowUnpaidApply && $allowUnpaidVote) {
        $membershipMsg = 'Your membership is not active, but you are permitted to apply for positions and vote in elections.';
    } elseif ($allowUnpaidApply) {
        $membershipMsg = 'Your membership is not active. You can apply for positions but cannot vote in elections.';
    } elseif ($allowUnpaidVote) {
        $membershipMsg = 'Your membership is not active. You can vote in elections but cannot apply for positions.';
    } else {
        $membershipMsg = 'Your membership is not active. You cannot apply or vote in elections.';
    }
}

$allowNominations  = getSetting('allow_member_nominations', '0') === '1';
$myNominations     = $allowNominations ? getUserNominationMap($userId) : [];
$nominationCounts  = $allowNominations ? getNominationCountMap()       : [];
?>

<section class="py-5 bg-light border-bottom">
  <div class="container">
    <h2 class="fw-bold mb-1"><i class="bi bi-ballot-fill me-2 text-primary"></i>Elections</h2>
    <p class="text-muted mb-0">View open positions, submit your candidacy, and vote for your preferred candidates.</p>
  </div>
</section>

<section class="py-5">
  <div class="container">

    <?php if ($membershipMsg): ?>
      <div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div><?= htmlspecialchars($membershipMsg, ENT_QUOTES) ?>
          <a href="<?= BASE_URL ?>/pages/payment.php" class="alert-link ms-1">Renew membership →</a>
        </div>
      </div>
    <?php endif; ?>

    <?php if (empty($positions)): ?>
      <div class="card shadow-sm">
        <div class="card-body text-center py-5 text-muted">
          <i class="bi bi-calendar-x fs-1"></i>
          <p class="mt-3 mb-0">No elections have been announced yet. Check back later.</p>
        </div>
      </div>
    <?php else: ?>

      <div class="row g-4">
        <?php foreach ($positions as $pos):
          $state         = electionState($pos);
          $meta          = electionStateMeta($state);
          $myApp         = userAppliedToPosition($userId, (int)$pos['id']);
          $alreadyVoted  = hasVoted($userId, (int)$pos['id']);
          $candidates    = ($state === 'candidates_announced' || $state === 'voting_open' || $state === 'ended')
                            ? getApprovedCandidates((int)$pos['id'])
                            : [];
          $totalVotes    = array_sum(array_column($candidates, 'vote_count'));
        ?>
        <div class="col-lg-6">
          <div class="card shadow-sm h-100">
            <div class="card-header bg-white py-3">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <h5 class="fw-bold mb-0 small"><?= htmlspecialchars($pos['title'], ENT_QUOTES) ?></h5>
                <span class="badge bg-<?= $meta['badge'] ?> text-nowrap">
                  <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
                </span>
              </div>
              <?php if ($pos['description']): ?>
                <p class="text-muted small mt-2 mb-0"><?= htmlspecialchars($pos['description'], ENT_QUOTES) ?></p>
              <?php endif; ?>
            </div>

            <div class="card-body">
              <!-- Dates -->
              <div class="row g-2 mb-3 text-center">
                <?php if ($state === 'upcoming' || $state === 'applications_open'): ?>
                <div class="col-6">
                  <div class="bg-light rounded p-2">
                    <div class="text-muted" style="font-size:.7rem;text-transform:uppercase;font-weight:600">Applications</div>
                    <div class="small fw-semibold">
                      <?= date('d M', strtotime($pos['application_start'])) ?> —
                      <?= date('d M Y', strtotime($pos['application_end'])) ?>
                    </div>
                  </div>
                </div>
                <?php endif; ?>
                <div class="col-<?= ($state === 'upcoming' || $state === 'applications_open') ? '6' : '12' ?>">
                  <div class="bg-light rounded p-2">
                    <div class="text-muted" style="font-size:.7rem;text-transform:uppercase;font-weight:600">Voting</div>
                    <div class="small fw-semibold">
                      <?= date('d M', strtotime($pos['voting_start'])) ?> —
                      <?= date('d M Y', strtotime($pos['voting_end'])) ?>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Stats -->
              <div class="d-flex gap-3 text-center mb-3">
                <div class="flex-fill">
                  <div class="fs-5 fw-bold text-primary"><?= (int)$pos['total_applicants'] ?></div>
                  <div class="text-muted" style="font-size:.75rem">Applicant(s)</div>
                </div>
                <div class="flex-fill">
                  <div class="fs-5 fw-bold text-success"><?= (int)$pos['approved_candidates'] ?></div>
                  <div class="text-muted" style="font-size:.75rem">Candidate(s)</div>
                </div>
                <div class="flex-fill">
                  <div class="fs-5 fw-bold text-dark"><?= number_format((int)$pos['total_votes']) ?></div>
                  <div class="text-muted" style="font-size:.75rem">Vote(s)</div>
                </div>
              </div>

              <!-- My application status -->
              <?php if ($myApp): ?>
                <div class="alert alert-<?= $myApp['status'] === 'approved' ? 'success' : ($myApp['status'] === 'rejected' ? 'danger' : 'info') ?> py-2 mb-3 small">
                  <i class="bi bi-person-check me-1"></i>
                  Your application is <strong><?= $myApp['status'] ?></strong>.
                  <?php if ($myApp['reviewer_notes']): ?>
                    <div class="mt-1 text-muted"><?= htmlspecialchars($myApp['reviewer_notes'], ENT_QUOTES) ?></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>

              <!-- Candidates list (once announced) -->
              <?php if (!empty($candidates)): ?>
                <div class="mb-3">
                  <div class="text-muted mb-2" style="font-size:.75rem;text-transform:uppercase;font-weight:600">
                    <?= $state === 'voting_open' ? 'Candidates — tap to vote' : 'Candidates' ?>
                  </div>
                  <?php foreach ($candidates as $c):
                    $pct = $totalVotes > 0 ? round(($c['vote_count'] / $totalVotes) * 100, 1) : 0;
                  ?>
                  <div class="d-flex align-items-center gap-2 py-2 border-bottom candidate-row"
                       data-app-id="<?= $c['id'] ?>">
                    <div class="flex-grow-1">
                      <div class="fw-semibold small">
                        <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name'], ENT_QUOTES) ?>
                      </div>
                      <?php if ($state === 'voting_open' || $state === 'ended'): ?>
                        <div class="progress mt-1" style="height:5px">
                          <div class="progress-bar vote-bar" data-app="<?= $c['id'] ?>"
                               style="width:<?= $pct ?>%"></div>
                        </div>
                        <div class="text-muted" style="font-size:.7rem">
                          <span class="candidate-votes" data-app="<?= $c['id'] ?>"><?= number_format((int)$c['vote_count']) ?></span> vote(s)
                          (<span class="vote-pct" data-app="<?= $c['id'] ?>"><?= $pct ?></span>%)
                        </div>
                      <?php endif; ?>
                    </div>
                    <?php if ($state === 'voting_open' && $canVote && !$alreadyVoted): ?>
                      <button class="btn btn-sm btn-outline-primary vote-btn flex-shrink-0"
                              data-pos-id="<?= $pos['id'] ?>"
                              data-app-id="<?= $c['id'] ?>"
                              data-name="<?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name'], ENT_QUOTES) ?>">
                        Vote
                      </button>
                    <?php endif; ?>
                    <?php if ($c['manifesto']): ?>
                      <button class="btn btn-sm btn-outline-secondary flex-shrink-0"
                              data-bs-toggle="modal" data-bs-target="#manifestoModal"
                              data-name="<?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name'], ENT_QUOTES) ?>"
                              data-manifesto="<?= htmlspecialchars($c['manifesto'], ENT_QUOTES) ?>">
                        <i class="bi bi-file-text"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <!-- Already voted -->
              <?php if ($alreadyVoted && $state !== 'upcoming'): ?>
                <div class="alert alert-success py-2 small mb-0">
                  <i class="bi bi-check-circle-fill me-1"></i>You have voted for this position.
                </div>
              <?php endif; ?>
            </div>

            <!-- Action buttons -->
            <div class="card-footer bg-white border-top-0">
              <?php if ($state === 'applications_open' && $canApply && !$myApp): ?>
                <?php if (!userHasActiveApplication($userId)): ?>
                  <button class="btn btn-primary btn-sm w-100"
                          data-bs-toggle="modal" data-bs-target="#applyModal"
                          data-pos-id="<?= $pos['id'] ?>"
                          data-pos-title="<?= htmlspecialchars($pos['title'], ENT_QUOTES) ?>">
                    <i class="bi bi-pencil-square me-1"></i>Apply for This Position
                  </button>
                <?php else: ?>
                  <span class="text-muted small">
                    <i class="bi bi-info-circle me-1"></i>You already have an active application for another position.
                  </span>
                <?php endif; ?>
              <?php elseif ($state === 'applications_open' && !$canApply): ?>
                <a href="<?= BASE_URL ?>/pages/payment.php" class="btn btn-warning btn-sm w-100">
                  <i class="bi bi-credit-card me-1"></i>Activate Membership to Apply
                </a>
              <?php elseif ($state === 'voting_open' && $canVote && !$alreadyVoted): ?>
                <div class="text-muted small text-center">
                  <i class="bi bi-hand-index me-1"></i>Select a candidate above and click Vote
                </div>
              <?php elseif ($state === 'voting_open' && !$canVote): ?>
                <a href="<?= BASE_URL ?>/pages/payment.php" class="btn btn-warning btn-sm w-100">
                  <i class="bi bi-credit-card me-1"></i>Activate Membership to Vote
                </a>
              <?php elseif ($state === 'ended'): ?>
                <div class="text-muted small text-center">
                  <i class="bi bi-flag-fill me-1"></i>This election has ended.
                </div>
              <?php endif; ?>

              <?php if ($allowNominations): ?>
                <?php
                  $myNom   = $myNominations[$pos['id']] ?? null;
                  $nomCount = $nominationCounts[$pos['id']] ?? 0;
                ?>
                <?php if ($state === 'applications_open'): ?>
                  <div class="mt-2 pt-2 border-top">
                    <?php if ($myNom): ?>
                      <div class="small text-muted">
                        <i class="bi bi-person-heart text-primary me-1"></i>You nominated
                        <strong><?= htmlspecialchars($myNom['nominee_first'] . ' ' . $myNom['nominee_last'], ENT_QUOTES) ?></strong>
                        &mdash; <a href="<?= BASE_URL ?>/pages/nominate.php?position_id=<?= $pos['id'] ?>" class="small">Change</a>
                      </div>
                    <?php else: ?>
                      <a href="<?= BASE_URL ?>/pages/nominate.php?position_id=<?= $pos['id'] ?>"
                         class="btn btn-outline-secondary btn-sm w-100">
                        <i class="bi bi-person-heart me-1"></i>Nominate a Member
                      </a>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
                <?php if ($nomCount > 0 || $state === 'applications_open'): ?>
                  <div class="text-center mt-2">
                    <a href="<?= BASE_URL ?>/pages/nomination_results.php?position_id=<?= $pos['id'] ?>"
                       class="btn btn-link btn-sm text-muted p-0" style="font-size:.8rem">
                      <i class="bi bi-bar-chart me-1"></i>View Nominations
                      <?= $nomCount > 0 ? '(' . $nomCount . ')' : '' ?>
                    </a>
                  </div>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

    <?php endif; ?>
  </div>
</section>

<!-- ── Apply Modal ────────────────────────────────────────────── -->
<div class="modal fade" id="applyModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="post" action="<?= BASE_URL ?>/pages/election_apply.php">
        <?= csrfField() ?>
        <input type="hidden" name="position_id" id="apply-pos-id">
        <div class="modal-header">
          <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Apply — <span id="apply-pos-title"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Your Manifesto / Campaign Statement</label>
            <textarea name="manifesto" class="form-control" rows="6" required
                      placeholder="Tell members why you're the right person for this position, your plans, and what you hope to achieve..."></textarea>
            <div class="form-text">This will be shown to voters once candidates are announced.</div>
          </div>
          <div class="alert alert-info py-2 small">
            <i class="bi bi-info-circle me-1"></i>
            You can only hold one active application at a time. Applications are reviewed by the NEC before candidates are announced.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-send me-1"></i>Submit Application
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── Manifesto Modal ────────────────────────────────────────── -->
<div class="modal fade" id="manifestoModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><span id="m-name"></span>'s Manifesto</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="m-text" class="bg-light rounded p-3" style="white-space:pre-wrap;font-size:.95rem;min-height:100px"></div>
      </div>
    </div>
  </div>
</div>

<!-- ── Vote Confirm Modal ─────────────────────────────────────── -->
<div class="modal fade" id="voteConfirmModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-ballot-fill me-2 text-success"></i>Confirm Your Vote</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p>You are about to vote for <strong id="vote-candidate-name"></strong>.</p>
        <p class="text-muted small mb-0">
          <i class="bi bi-exclamation-triangle me-1"></i>
          This action is irreversible. You can only vote once per position.
        </p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success fw-semibold" id="confirmVoteBtn">
          <i class="bi bi-check-lg me-1"></i>Yes, Submit My Vote
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Toast -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index:1100">
  <div id="voteToast" class="toast align-items-center border-0" role="alert">
    <div class="d-flex">
      <div class="toast-body" id="voteToastMsg"></div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
</div>

<script>
// Apply modal
document.getElementById('applyModal').addEventListener('show.bs.modal', function(e) {
  var btn = e.relatedTarget;
  document.getElementById('apply-pos-id').value        = btn.dataset.posId;
  document.getElementById('apply-pos-title').textContent = btn.dataset.posTitle;
});

// Manifesto modal
document.getElementById('manifestoModal').addEventListener('show.bs.modal', function(e) {
  var btn = e.relatedTarget;
  document.getElementById('m-name').textContent = btn.dataset.name;
  document.getElementById('m-text').textContent = btn.dataset.manifesto || '(No manifesto provided)';
});

// Voting
var pendingVote = null;
var voteModal   = new bootstrap.Modal(document.getElementById('voteConfirmModal'));
var toast       = new bootstrap.Toast(document.getElementById('voteToast'), {delay: 5000});

document.querySelectorAll('.vote-btn').forEach(function(btn) {
  btn.addEventListener('click', function() {
    pendingVote = {posId: btn.dataset.posId, appId: btn.dataset.appId};
    document.getElementById('vote-candidate-name').textContent = btn.dataset.name;
    voteModal.show();
  });
});

document.getElementById('confirmVoteBtn').addEventListener('click', function() {
  if (!pendingVote) return;
  var btn = this;
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Submitting...';

  var fd = new FormData();
  fd.append('position_id',    pendingVote.posId);
  fd.append('application_id', pendingVote.appId);
  fd.append('csrf_token',     document.querySelector('input[name=csrf_token]').value);

  fetch('<?= BASE_URL ?>/api/vote.php', {method: 'POST', body: fd})
    .then(function(r) { return r.json(); })
    .then(function(data) {
      voteModal.hide();
      var toastEl = document.getElementById('voteToast');
      var msgEl   = document.getElementById('voteToastMsg');

      if (data.success) {
        toastEl.classList.remove('bg-danger','text-white');
        toastEl.classList.add('bg-success','text-white');
        msgEl.textContent = data.message;
        // Update vote bars
        if (data.candidates) {
          var total = data.total_votes || 0;
          data.candidates.forEach(function(c) {
            var pct = total > 0 ? Math.round((c.vote_count / total) * 1000) / 10 : 0;
            document.querySelectorAll('.candidate-votes[data-app="' + c.application_id + '"]')
              .forEach(function(el) { el.textContent = c.vote_count; });
            document.querySelectorAll('.vote-bar[data-app="' + c.application_id + '"]')
              .forEach(function(el) { el.style.width = pct + '%'; });
            document.querySelectorAll('.vote-pct[data-app="' + c.application_id + '"]')
              .forEach(function(el) { el.textContent = pct; });
          });
          // Hide all vote buttons for this position
          document.querySelectorAll('.vote-btn[data-pos-id="' + pendingVote.posId + '"]')
            .forEach(function(b) { b.remove(); });
        }
      } else {
        toastEl.classList.remove('bg-success','text-white');
        toastEl.classList.add('bg-danger','text-white');
        msgEl.textContent = data.error || 'An error occurred.';
      }
      toast.show();
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Yes, Submit My Vote';
      pendingVote = null;
    })
    .catch(function() {
      voteModal.hide();
      var toastEl = document.getElementById('voteToast');
      toastEl.classList.add('bg-danger','text-white');
      document.getElementById('voteToastMsg').textContent = 'Network error. Please try again.';
      toast.show();
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Yes, Submit My Vote';
      pendingVote = null;
    });
});

// Live refresh for voting_open positions
(function() {
  var livePositions = <?php
    $liveIds = [];
    foreach ($positions as $p) {
        if (electionState($p) === 'voting_open') $liveIds[] = (int)$p['id'];
    }
    echo json_encode($liveIds);
  ?>;
  if (!livePositions.length) return;
  function refreshVotes() {
    livePositions.forEach(function(posId) {
      fetch('<?= BASE_URL ?>/api/election_results.php?position_id=' + posId)
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (!data.candidates) return;
          var total = data.total_votes || 0;
          data.candidates.forEach(function(c) {
            var pct = total > 0 ? Math.round((c.vote_count / total) * 1000) / 10 : 0;
            document.querySelectorAll('.candidate-votes[data-app="' + c.application_id + '"]')
              .forEach(function(el) { el.textContent = c.vote_count; });
            document.querySelectorAll('.vote-bar[data-app="' + c.application_id + '"]')
              .forEach(function(el) { el.style.width = pct + '%'; });
            document.querySelectorAll('.vote-pct[data-app="' + c.application_id + '"]')
              .forEach(function(el) { el.textContent = pct; });
          });
        })
        .catch(function() {});
    });
  }
  setInterval(refreshVotes, 20000);
})();
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
