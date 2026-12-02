<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/committee_functions.php';

$pageTitle = 'Committees';
$db = getDB();

// Chair actions (complete / dissolve)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action      = $_POST['action']       ?? '';
    $committeeId = (int)($_POST['committee_id'] ?? 0);
    $userId      = (int)$_SESSION['user_id'];

    if ($committeeId > 0 && in_array($action, ['complete', 'dissolve'], true)) {
        if (isCommitteeChair($userId, $committeeId)) {
            $newStatus = $action === 'complete' ? 'completed' : 'dissolved';
            $db->prepare('UPDATE committees SET status=:s WHERE id=:id')
               ->execute([':s' => $newStatus, ':id' => $committeeId]);
            setFlash('success', 'Committee marked as ' . $newStatus . '.');
        } else {
            setFlash('danger', 'Only the committee chair can perform this action.');
        }
    }
    header('Location: committees.php');
    exit;
}

$userId  = (int)$_SESSION['user_id'];
$isAdmin = in_array(currentRole(), ['admin', 'financial_secretary'], true);

if ($isAdmin) {
    $committees = getAllCommittees();
} else {
    // Only show committees the user is a member of
    $db = getDB();
    $stmt = $db->prepare('
        SELECT c.*,
               (SELECT COUNT(*) FROM committee_members WHERE committee_id = c.id) AS member_count,
               (SELECT CONCAT(u2.first_name," ",u2.last_name)
                FROM committee_members cm2
                JOIN users u2 ON u2.id = cm2.user_id
                WHERE cm2.committee_id = c.id AND cm2.role = "chair"
                LIMIT 1) AS chair_name
        FROM committees c
        JOIN committee_members cm ON cm.committee_id = c.id AND cm.user_id = :uid
        WHERE c.status IN ("active","completed")
        ORDER BY c.start_date DESC
    ');
    $stmt->execute([':uid' => $userId]);
    $committees = $stmt->fetchAll();
}

require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-5 bg-light border-bottom">
  <div class="container">
    <h2 class="fw-bold mb-1"><i class="bi bi-people-fill me-2 text-primary"></i>Committees</h2>
    <p class="text-muted mb-0">View all active committees and their members.</p>
  </div>
</section>

<section class="py-5">
  <div class="container">

    <?= renderFlash() ?>

    <?php if (empty($committees)): ?>
      <div class="card shadow-sm">
        <div class="card-body text-center py-5 text-muted">
          <i class="bi bi-people fs-1"></i>
          <p class="mt-3 mb-0">No committees have been created yet.</p>
        </div>
      </div>
    <?php else: ?>

    <div class="row g-4">
      <?php foreach ($committees as $c):
        $meta     = committeeStatusMeta($c['status']);
        $durEnd   = ($c['status'] !== 'active' && $c['end_date']) ? $c['end_date'] : null;
        $duration = committeeDuration($c['start_date'], $durEnd);
        $isChair  = isCommitteeChair($userId, (int)$c['id']);
      ?>
      <div class="col-md-6 col-xl-4">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-start gap-2">
            <h6 class="fw-bold mb-0"><?= htmlspecialchars($c['name'], ENT_QUOTES) ?></h6>
            <span class="badge bg-<?= $meta['badge'] ?> text-nowrap">
              <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
            </span>
          </div>
          <div class="card-body">
            <?php if ($c['purpose']): ?>
              <p class="text-muted small mb-3"><?= htmlspecialchars($c['purpose'], ENT_QUOTES) ?></p>
            <?php endif; ?>

            <div class="row g-2 text-center mb-3">
              <div class="col-4">
                <div class="bg-light rounded p-2">
                  <div class="fs-5 fw-bold text-primary"><?= (int)$c['member_count'] ?></div>
                  <div class="text-muted" style="font-size:.7rem">Members</div>
                </div>
              </div>
              <div class="col-4">
                <div class="bg-light rounded p-2">
                  <div class="fw-semibold small"><?= date('M Y', strtotime($c['start_date'])) ?></div>
                  <div class="text-muted" style="font-size:.7rem">Started</div>
                </div>
              </div>
              <div class="col-4">
                <div class="bg-light rounded p-2">
                  <div class="fw-semibold small"><?= $duration ?></div>
                  <div class="text-muted" style="font-size:.7rem">Duration</div>
                </div>
              </div>
            </div>

            <?php if ($c['chair_name']): ?>
              <div class="small mb-3">
                <span class="text-muted">Chair: </span>
                <span class="fw-semibold">
                  <i class="bi bi-person-badge-fill text-warning me-1"></i>
                  <?= htmlspecialchars($c['chair_name'], ENT_QUOTES) ?>
                </span>
                <?php if ($isChair): ?>
                  <span class="badge bg-warning text-dark ms-1 small">You</span>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Chair actions -->
            <?php if ($isChair && $c['status'] === 'active'): ?>
              <div class="d-flex gap-2 mt-2">
                <form method="post" onsubmit="return confirm('Mark this committee as completed?')">
                  <?= csrfField() ?>
                  <input type="hidden" name="action"       value="complete">
                  <input type="hidden" name="committee_id" value="<?= $c['id'] ?>">
                  <button class="btn btn-sm btn-outline-info">
                    <i class="bi bi-flag me-1"></i>Mark Completed
                  </button>
                </form>
                <form method="post" onsubmit="return confirm('Dissolve this committee? This cannot be undone by members.')">
                  <?= csrfField() ?>
                  <input type="hidden" name="action"       value="dissolve">
                  <input type="hidden" name="committee_id" value="<?= $c['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-x-circle me-1"></i>Dissolve
                  </button>
                </form>
              </div>
            <?php endif; ?>
          </div>
          <div class="card-footer bg-white border-top-0">
            <a href="committee_detail.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary w-100">
              <i class="bi bi-eye me-1"></i>View Committee
            </a>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php endif; ?>
  </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
