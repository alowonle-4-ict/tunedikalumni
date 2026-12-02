<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$db = getDB();
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

$total = (int)$db->query(
    'SELECT COUNT(*) FROM announcements
     WHERE (published_at IS NULL OR published_at <= NOW())
       AND (expires_at IS NULL OR expires_at > NOW())'
)->fetchColumn();

$stmt = $db->prepare(
    'SELECT a.*, u.first_name, u.last_name
     FROM announcements a JOIN users u ON u.id = a.created_by
     WHERE (a.published_at IS NULL OR a.published_at <= NOW())
       AND (a.expires_at IS NULL OR a.expires_at > NOW())
     ORDER BY FIELD(a.priority,"urgent","important","normal"), a.created_at DESC
     LIMIT :lim OFFSET :off'
);
$stmt->bindValue(':lim',  $limit,  \PDO::PARAM_INT);
$stmt->bindValue(':off',  $offset, \PDO::PARAM_INT);
$stmt->execute();
$announcements = $stmt->fetchAll();

$pages = (int)ceil($total / $limit);

$priorityConfig = [
    'urgent'    => ['badge' => 'danger',    'icon' => 'bi-exclamation-octagon-fill', 'bg' => 'border-start border-danger border-4'],
    'important' => ['badge' => 'warning',   'icon' => 'bi-exclamation-triangle-fill', 'bg' => 'border-start border-warning border-4'],
    'normal'    => ['badge' => 'secondary', 'icon' => 'bi-info-circle-fill',          'bg' => ''],
];

$pageTitle = 'Announcements';
require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-4 bg-light border-bottom">
  <div class="container">
    <h2 class="fw-bold mb-0"><i class="bi bi-megaphone-fill me-2"></i>Announcements</h2>
    <p class="text-muted small mb-0">Latest updates and notices from the Alumni Association</p>
  </div>
</section>

<section class="py-5">
  <div class="container" style="max-width:760px">

    <?= renderFlash() ?>

    <?php if (empty($announcements)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-megaphone fs-1"></i>
        <p class="mt-3">No announcements at the moment. Check back later.</p>
      </div>
    <?php else: ?>
      <div class="d-flex flex-column gap-3">
        <?php foreach ($announcements as $a):
          $cfg = $priorityConfig[$a['priority']] ?? $priorityConfig['normal'];
        ?>
          <div class="card shadow-sm <?= $cfg['bg'] ?>">
            <div class="card-body">
              <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                <h5 class="fw-bold mb-0"><?= htmlspecialchars($a['title'], ENT_QUOTES) ?></h5>
                <span class="badge bg-<?= $cfg['badge'] ?> flex-shrink-0">
                  <i class="bi <?= $cfg['icon'] ?> me-1"></i><?= ucfirst($a['priority']) ?>
                </span>
              </div>
              <p class="mb-3" style="white-space:pre-wrap;color:#444"><?= htmlspecialchars($a['body'], ENT_QUOTES) ?></p>
              <div class="text-muted small">
                <i class="bi bi-person me-1"></i><?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name'], ENT_QUOTES) ?>
                &nbsp;&middot;&nbsp;
                <i class="bi bi-clock me-1"></i><?= date('d M Y, H:i', strtotime($a['created_at'])) ?>
                <?php if ($a['expires_at']): ?>
                  &nbsp;&middot;&nbsp;<i class="bi bi-hourglass me-1"></i>Expires <?= date('d M Y', strtotime($a['expires_at'])) ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($pages > 1): ?>
        <nav class="mt-4">
          <ul class="pagination justify-content-center">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
          </ul>
        </nav>
      <?php endif; ?>
    <?php endif; ?>

  </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
