<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/forum_functions.php';

$pageTitle  = 'Forum';
$categories = getAllForumCategories();

require_once ROOT_PATH . '/includes/header.php';
?>

<style>
.forum-cat-row { transition: background .15s; }
.forum-cat-row:hover { background: #f8f9ff; }
.forum-link { color: var(--bs-primary); word-break: break-all; }
</style>

<!-- ── Header ─────────────────────────────────────────────────── -->
<div class="bg-primary text-white py-4 mb-0">
  <div class="container">
    <h2 class="fw-bold mb-0"><i class="bi bi-chat-dots-fill me-2"></i>Alumni Forum</h2>
    <p class="mb-0 opacity-75 small">Connect, share ideas, ask questions and stay informed.</p>
  </div>
</div>

<div class="container py-4">

  <?= renderFlash() ?>

  <?php if (empty($categories)): ?>
    <div class="card shadow-sm">
      <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-chat-square-dots fs-1"></i>
        <p class="mt-3 mb-0">No forum categories have been created yet. Check back later.</p>
        <?php if (in_array(currentRole(), ['admin'])): ?>
          <a href="<?= BASE_URL ?>/admin/forum.php" class="btn btn-primary btn-sm mt-3">
            <i class="bi bi-plus me-1"></i>Create First Category
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>

  <div class="card shadow-sm overflow-hidden">
    <?php foreach ($categories as $i => $cat): ?>
    <div class="forum-cat-row p-0 <?= $i > 0 ? 'border-top' : '' ?>">
      <div class="d-flex align-items-center gap-3 px-4 py-3 flex-wrap">

        <!-- Icon -->
        <div class="flex-shrink-0 d-none d-sm-flex align-items-center justify-content-center rounded-circle"
             style="width:48px;height:48px;background:rgba(13,71,161,.1)">
          <i class="bi <?= htmlspecialchars($cat['icon'], ENT_QUOTES) ?> fs-4 text-primary"></i>
        </div>

        <!-- Name + description + last activity -->
        <div class="flex-grow-1 min-w-0">
          <a href="<?= BASE_URL ?>/pages/forum_category.php?id=<?= $cat['id'] ?>"
             class="fw-bold text-decoration-none text-dark d-block">
            <?= htmlspecialchars($cat['name'], ENT_QUOTES) ?>
          </a>
          <?php if ($cat['description']): ?>
            <div class="text-muted small"><?= htmlspecialchars($cat['description'], ENT_QUOTES) ?></div>
          <?php endif; ?>
          <?php if ($cat['last_topic_id']): ?>
            <div class="mt-1" style="font-size:.75rem">
              <i class="bi bi-arrow-return-right text-muted me-1"></i>
              <a href="<?= BASE_URL ?>/pages/forum_topic.php?id=<?= $cat['last_topic_id'] ?>"
                 class="text-muted text-decoration-none">
                <?= htmlspecialchars(mb_strimwidth($cat['last_topic_title'], 0, 55, '…'), ENT_QUOTES) ?>
              </a>
              <?php if ($cat['last_poster_name']): ?>
                <span class="text-muted">by <?= htmlspecialchars($cat['last_poster_name'], ENT_QUOTES) ?></span>
              <?php endif; ?>
              <?php if ($cat['last_activity']): ?>
                · <span class="text-muted"><?= timeAgo($cat['last_activity']) ?></span>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <div class="text-muted mt-1" style="font-size:.75rem"><em>No topics yet.</em></div>
          <?php endif; ?>
        </div>

        <!-- Stats -->
        <div class="d-flex gap-4 text-center flex-shrink-0 ms-auto">
          <div>
            <div class="fw-bold"><?= number_format((int)$cat['topic_count']) ?></div>
            <div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Topics</div>
          </div>
          <div>
            <div class="fw-bold"><?= number_format((int)$cat['post_count']) ?></div>
            <div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Posts</div>
          </div>
        </div>

      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php endif; ?>

  <!-- Forum stats bar -->
  <?php
    $totalTopics = getDB()->query('SELECT COUNT(*) FROM forum_topics')->fetchColumn();
    $totalPosts  = getDB()->query('SELECT COUNT(*) FROM forum_posts WHERE is_deleted = 0')->fetchColumn();
    $totalUsers  = getDB()->query('SELECT COUNT(DISTINCT user_id) FROM forum_posts WHERE is_deleted = 0')->fetchColumn();
  ?>
  <div class="card mt-3 shadow-sm">
    <div class="card-body py-2 px-4 d-flex flex-wrap gap-4">
      <span class="text-muted small">
        <i class="bi bi-chat-dots me-1"></i>
        <strong><?= number_format((int)$totalTopics) ?></strong> topics
      </span>
      <span class="text-muted small">
        <i class="bi bi-chat-text me-1"></i>
        <strong><?= number_format((int)$totalPosts) ?></strong> posts
      </span>
      <span class="text-muted small">
        <i class="bi bi-people me-1"></i>
        <strong><?= number_format((int)$totalUsers) ?></strong> contributors
      </span>
    </div>
  </div>

</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
