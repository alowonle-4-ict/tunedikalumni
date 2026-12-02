<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/election_functions.php';

$pageTitle = 'Nomination Results';

if (getSetting('allow_member_nominations', '0') !== '1') {
    setFlash('danger', 'Member nominations are not currently enabled.');
    redirect(BASE_URL . '/pages/elections.php');
}

$userId      = (int)currentUser()['id'];
$filterPosId = (int)($_GET['position_id'] ?? 0);

$allPositions = getAllPositions();
$positions    = $filterPosId > 0
    ? array_filter($allPositions, fn($p) => (int)$p['id'] === $filterPosId)
    : $allPositions;

require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-5 bg-light border-bottom">
  <div class="container">
    <a href="<?= BASE_URL ?>/pages/elections.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>Back to Elections
    </a>
    <h2 class="fw-bold mt-2 mb-1">
      <i class="bi bi-bar-chart-fill me-2 text-primary"></i>Nomination Results
    </h2>
    <p class="text-muted mb-0">
      Members' nominations ranked by the number of votes of confidence received.
    </p>
  </div>
</section>

<section class="py-5">
  <div class="container">

    <?= renderFlash() ?>

    <!-- Position filter pills -->
    <?php if (count($allPositions) > 1): ?>
      <div class="mb-4 d-flex gap-2 flex-wrap">
        <a href="<?= BASE_URL ?>/pages/nomination_results.php"
           class="btn btn-sm <?= $filterPosId === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">
          All Positions
        </a>
        <?php foreach ($allPositions as $p): ?>
          <a href="<?= BASE_URL ?>/pages/nomination_results.php?position_id=<?= $p['id'] ?>"
             class="btn btn-sm <?= $filterPosId === (int)$p['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <?= htmlspecialchars($p['title'], ENT_QUOTES) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (empty($positions)): ?>
      <div class="card shadow-sm">
        <div class="card-body text-center py-5 text-muted">
          <i class="bi bi-calendar-x fs-1"></i>
          <p class="mt-3 mb-0">No election positions found.</p>
        </div>
      </div>

    <?php else: ?>
      <?php foreach ($positions as $pos):
        $state          = electionState($pos);
        $meta           = electionStateMeta($state);
        $results        = getNominationResults((int)$pos['id']);
        $totalNoms      = getTotalNominations((int)$pos['id']);
        $myNom          = getUserNomination($userId, (int)$pos['id']);
      ?>

      <div class="card shadow-sm mb-4">

        <!-- Header -->
        <div class="card-header bg-white py-3">
          <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
            <div>
              <h5 class="fw-bold mb-1"><?= htmlspecialchars($pos['title'], ENT_QUOTES) ?></h5>
              <?php if ($pos['description']): ?>
                <p class="text-muted small mb-0"><?= htmlspecialchars($pos['description'], ENT_QUOTES) ?></p>
              <?php endif; ?>
            </div>
            <div class="d-flex gap-2 align-items-center flex-wrap">
              <span class="badge bg-<?= $meta['badge'] ?>">
                <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
              </span>
              <span class="badge bg-secondary">
                <i class="bi bi-person-heart me-1"></i><?= $totalNoms ?> Nomination<?= $totalNoms !== 1 ? 's' : '' ?>
              </span>
            </div>
          </div>
        </div>

        <!-- My nomination callout -->
        <?php if ($myNom): ?>
          <div class="px-4 pt-3">
            <div class="alert alert-info py-2 small d-flex align-items-center gap-2 mb-0">
              <i class="bi bi-person-check-fill flex-shrink-0"></i>
              <span>
                You nominated
                <strong><?= htmlspecialchars($myNom['nominee_first'] . ' ' . $myNom['nominee_last'], ENT_QUOTES) ?></strong>
                <?php if ($myNom['message']): ?>
                  &mdash; <em>"<?= htmlspecialchars($myNom['message'], ENT_QUOTES) ?>"</em>
                <?php endif; ?>
              </span>
            </div>
          </div>
        <?php endif; ?>

        <!-- Results table -->
        <div class="card-body <?= $myNom ? 'pt-3' : '' ?>">
          <?php if (empty($results)): ?>
            <p class="text-muted small text-center py-3 mb-0">
              <i class="bi bi-inbox me-1"></i>No nominations have been submitted for this position yet.
            </p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-custom mb-0 align-middle">
                <thead>
                  <tr>
                    <th style="width:42px">#</th>
                    <th>Nominee</th>
                    <th class="text-center" style="width:120px">Nominations</th>
                    <th>Share</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($results as $i => $r):
                    $pct        = $totalNoms > 0 ? round($r['nomination_count'] / $totalNoms * 100, 1) : 0;
                    $isMyPick   = $myNom && (int)$myNom['nominee_id'] === (int)$r['nominee_id'];
                    $isLeading  = $i === 0;
                  ?>
                  <tr <?= $isMyPick ? 'class="table-primary"' : '' ?>>
                    <td class="fw-bold text-muted small"><?= $i + 1 ?></td>
                    <td>
                      <div class="fw-semibold small">
                        <?php if ($isLeading): ?>
                          <i class="bi bi-star-fill text-warning me-1" title="Leading nominee"></i>
                        <?php endif; ?>
                        <?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name'], ENT_QUOTES) ?>
                        <?php if ($isMyPick): ?>
                          <span class="badge bg-primary ms-1" style="font-size:.65rem">Your pick</span>
                        <?php endif; ?>
                      </div>
                    </td>
                    <td class="text-center fw-bold"><?= (int)$r['nomination_count'] ?></td>
                    <td style="min-width:140px">
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1" style="height:8px">
                          <div class="progress-bar <?= $isLeading ? 'bg-warning' : '' ?>"
                               style="width:<?= $pct ?>%"></div>
                        </div>
                        <small class="text-muted text-nowrap"><?= $pct ?>%</small>
                      </div>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <!-- Footer: nominate / change action -->
        <?php if ($state === 'applications_open'): ?>
          <div class="card-footer bg-white text-end">
            <?php if (!$myNom): ?>
              <a href="<?= BASE_URL ?>/pages/nominate.php?position_id=<?= $pos['id'] ?>"
                 class="btn btn-primary btn-sm">
                <i class="bi bi-person-heart me-1"></i>Nominate a Member
              </a>
            <?php else: ?>
              <a href="<?= BASE_URL ?>/pages/nominate.php?position_id=<?= $pos['id'] ?>"
                 class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-pencil me-1"></i>Change My Nomination
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>

      </div>
      <?php endforeach; ?>

    <?php endif; ?>
  </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
