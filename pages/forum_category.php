<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/forum_functions.php';

$categoryId = (int)($_GET['id'] ?? 0);
$category   = getForumCategoryById($categoryId);
if (!$category) {
    setFlash('danger', 'Category not found.');
    header('Location: ' . BASE_URL . '/pages/forum.php');
    exit;
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$topics     = getTopicsByCategory($categoryId, $page);
$totalTopics= countTopicsInCategory($categoryId);
$totalPages = (int)ceil($totalTopics / FORUM_TOPICS_PER_PAGE);
$pageUrl    = BASE_URL . '/pages/forum_category.php?id=' . $categoryId . '&page=';

$pageTitle  = htmlspecialchars($category['name'], ENT_QUOTES) . ' — Forum';

require_once ROOT_PATH . '/includes/header.php';
?>

<style>
.topic-row { transition: background .12s; }
.topic-row:hover { background: #f8f9ff; }
.topic-row.pinned { background: #fffde7; }
.topic-row.pinned:hover { background: #fff9c4; }
</style>

<!-- ── Breadcrumb ──────────────────────────────────────────────── -->
<div class="bg-light border-bottom py-2">
  <div class="container">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0 small">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/pages/forum.php">Forum</a></li>
        <li class="breadcrumb-item active"><?= htmlspecialchars($category['name'], ENT_QUOTES) ?></li>
      </ol>
    </nav>
  </div>
</div>

<div class="container py-4">

  <?= renderFlash() ?>

  <!-- Header -->
  <div class="d-flex align-items-start justify-content-between flex-wrap gap-3 mb-4">
    <div>
      <h3 class="fw-bold mb-1">
        <i class="bi <?= htmlspecialchars($category['icon'], ENT_QUOTES) ?> me-2 text-primary"></i>
        <?= htmlspecialchars($category['name'], ENT_QUOTES) ?>
      </h3>
      <?php if ($category['description']): ?>
        <p class="text-muted mb-0 small"><?= htmlspecialchars($category['description'], ENT_QUOTES) ?></p>
      <?php endif; ?>
      <div class="text-muted small mt-1"><?= number_format($totalTopics) ?> topic(s)</div>
    </div>
    <a href="<?= BASE_URL ?>/pages/forum_new_topic.php?category_id=<?= $categoryId ?>"
       class="btn btn-primary">
      <i class="bi bi-pencil-square me-1"></i>New Topic
    </a>
  </div>

  <!-- Topics table -->
  <div class="card shadow-sm overflow-hidden mb-3">

    <?php if (empty($topics)): ?>
      <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-chat-square fs-1"></i>
        <p class="mt-3 mb-1">No topics in this category yet.</p>
        <a href="<?= BASE_URL ?>/pages/forum_new_topic.php?category_id=<?= $categoryId ?>"
           class="btn btn-primary btn-sm">Start the first topic</a>
      </div>
    <?php else: ?>

    <!-- Column headers -->
    <div class="d-flex px-3 py-2 bg-light border-bottom small text-muted fw-semibold" style="font-size:.75rem">
      <div class="flex-grow-1">TOPIC</div>
      <div class="text-center" style="width:70px">REPLIES</div>
      <div class="text-center" style="width:70px">VIEWS</div>
      <div class="d-none d-md-block" style="width:180px">LAST POST</div>
    </div>

    <?php foreach ($topics as $t): ?>
    <div class="topic-row d-flex align-items-center px-3 py-3 border-bottom gap-3 <?= $t['is_pinned'] ? 'pinned' : '' ?>">

      <!-- Avatar + info -->
      <img src="<?= htmlspecialchars(userAvatarUrl(['first_name'=>$t['first_name'],'last_name'=>$t['last_name'],'profile_picture'=>$t['profile_picture']??null]), ENT_QUOTES) ?>"
           alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" class="d-none d-sm-block">

      <!-- Topic details -->
      <div class="flex-grow-1 min-w-0">
        <div class="fw-semibold">
          <?php if ($t['is_pinned']): ?>
            <i class="bi bi-pin-angle-fill text-warning me-1" title="Pinned"></i>
          <?php endif; ?>
          <?php if ($t['is_locked']): ?>
            <i class="bi bi-lock-fill text-secondary me-1" title="Locked"></i>
          <?php endif; ?>
          <a href="<?= BASE_URL ?>/pages/forum_topic.php?id=<?= $t['id'] ?>"
             class="text-decoration-none text-dark">
            <?= htmlspecialchars($t['title'], ENT_QUOTES) ?>
          </a>
        </div>
        <div class="text-muted small mt-1">
          by <strong><?= htmlspecialchars($t['first_name'] . ' ' . $t['last_name'], ENT_QUOTES) ?></strong>
          · <?= timeAgo($t['created_at']) ?>
        </div>
      </div>

      <!-- Stats -->
      <div class="text-center flex-shrink-0" style="width:70px">
        <div class="fw-semibold small"><?= number_format(max(0, (int)$t['reply_count'])) ?></div>
        <div class="text-muted" style="font-size:.68rem">replies</div>
      </div>
      <div class="text-center flex-shrink-0" style="width:70px">
        <div class="fw-semibold small"><?= number_format((int)$t['views']) ?></div>
        <div class="text-muted" style="font-size:.68rem">views</div>
      </div>

      <!-- Last post -->
      <div class="d-none d-md-block flex-shrink-0 text-end" style="width:180px">
        <?php if ($t['last_first']): ?>
          <div class="small fw-semibold text-truncate">
            <?= htmlspecialchars($t['last_first'] . ' ' . $t['last_last'], ENT_QUOTES) ?>
          </div>
        <?php endif; ?>
        <div class="text-muted" style="font-size:.72rem"><?= timeAgo($t['last_post_at']) ?></div>
        <a href="<?= BASE_URL ?>/pages/forum_topic.php?id=<?= $t['id'] ?>&last=1"
           class="text-muted" style="font-size:.68rem" title="Go to last post">
          <i class="bi bi-arrow-right-circle"></i>
        </a>
      </div>

    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Pagination -->
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
    <?= forumPagination($page, $totalPages, $pageUrl) ?>
    <div class="text-muted small">
      Showing <?= min(($page-1)*FORUM_TOPICS_PER_PAGE+1, $totalTopics) ?>–<?= min($page*FORUM_TOPICS_PER_PAGE, $totalTopics) ?>
      of <?= number_format($totalTopics) ?>
    </div>
  </div>

</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
