<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/forum_functions.php';

$topicId = (int)($_GET['id'] ?? 0);
$topic   = getTopicById($topicId);

if (!$topic) {
    setFlash('danger', 'Topic not found.');
    header('Location: ' . BASE_URL . '/pages/forum.php');
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$userRole  = currentRole();
$isAdmin   = in_array($userRole, ['admin'], true);
$totalPosts= countPostsInTopic($topicId);
$totalPages= (int)ceil($totalPosts / FORUM_POSTS_PER_PAGE);

// ── Jump to last post ──────────────────────────────────────────
if (isset($_GET['last'])) {
    $lastPage = max(1, $totalPages);
    header('Location: ' . BASE_URL . '/pages/forum_topic.php?id=' . $topicId . '&page=' . $lastPage . '#reply-form');
    exit;
}

$page    = max(1, min((int)($_GET['page'] ?? 1), max(1, $totalPages)));
$pageUrl = BASE_URL . '/pages/forum_topic.php?id=' . $topicId . '&page=';

// ── Increment view count (once per session) ────────────────────
$viewKey = 'forum_viewed_' . $topicId;
if (empty($_SESSION[$viewKey])) {
    getDB()->prepare('UPDATE forum_topics SET views = views + 1 WHERE id = :id')
           ->execute([':id' => $topicId]);
    $_SESSION[$viewKey] = true;
}

// ── POST actions ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $db     = getDB();

    // ── Reply ──────────────────────────────────────────────────
    if ($action === 'reply' && !$topic['is_locked']) {
        $body        = trim($_POST['body']          ?? '');
        $quotePostId = (int)($_POST['quote_post_id'] ?? 0) ?: null;

        if (mb_strlen($body) < 2) {
            setFlash('danger', 'Reply cannot be empty.');
        } else {
            // Validate quoted post belongs to this topic
            if ($quotePostId) {
                $qCheck = $db->prepare('SELECT id FROM forum_posts WHERE id=:id AND topic_id=:tid LIMIT 1');
                $qCheck->execute([':id' => $quotePostId, ':tid' => $topicId]);
                if (!$qCheck->fetch()) $quotePostId = null;
            }

            $db->prepare(
                'INSERT INTO forum_posts (topic_id, user_id, body, quote_post_id)
                 VALUES (:tid, :uid, :b, :qid)'
            )->execute([':tid' => $topicId, ':uid' => $userId, ':b' => $body, ':qid' => $quotePostId]);

            $db->prepare(
                'UPDATE forum_topics SET last_post_at=NOW(), last_post_user_id=:uid WHERE id=:id'
            )->execute([':uid' => $userId, ':id' => $topicId]);

            $newTotal = countPostsInTopic($topicId);
            $lastPage = (int)ceil($newTotal / FORUM_POSTS_PER_PAGE);
            header('Location: ' . BASE_URL . '/pages/forum_topic.php?id=' . $topicId . '&page=' . $lastPage . '#bottom');
            exit;
        }
    }

    // ── Edit post ──────────────────────────────────────────────
    if ($action === 'edit_post') {
        $postId  = (int)($_POST['post_id'] ?? 0);
        $body    = trim($_POST['body']     ?? '');
        $post    = getPostById($postId);

        $canEdit = $post && !$post['is_deleted'] && (
            ($post['user_id'] === $userId && (time() - strtotime($post['created_at'])) < 1800)
            || $isAdmin
        );

        if ($canEdit && mb_strlen($body) >= 2) {
            $db->prepare(
                'UPDATE forum_posts SET body=:b, edited_at=NOW() WHERE id=:id AND topic_id=:tid'
            )->execute([':b' => $body, ':id' => $postId, ':tid' => $topicId]);
            setFlash('success', 'Post updated.');
        } else {
            setFlash('danger', 'Cannot edit this post.');
        }
    }

    // ── Delete post ────────────────────────────────────────────
    if ($action === 'delete_post') {
        $postId = (int)($_POST['post_id'] ?? 0);
        $post   = getPostById($postId);

        $canDelete = $post && !$post['is_deleted'] && (
            ($post['user_id'] === $userId && (time() - strtotime($post['created_at'])) < 1800)
            || $isAdmin
        );

        if ($canDelete) {
            // If it's the first post (topic opener), delete the whole topic
            $firstPost = $db->prepare(
                'SELECT id FROM forum_posts WHERE topic_id=:tid ORDER BY created_at ASC LIMIT 1'
            );
            $firstPost->execute([':tid' => $topicId]);
            $firstId = (int)$firstPost->fetchColumn();

            if ($firstId === $postId && $isAdmin) {
                $db->prepare('DELETE FROM forum_topics WHERE id=:id')->execute([':id' => $topicId]);
                setFlash('success', 'Topic deleted.');
                header('Location: ' . BASE_URL . '/pages/forum_category.php?id=' . $topic['category_id']);
                exit;
            } else {
                $db->prepare('UPDATE forum_posts SET is_deleted=1 WHERE id=:id')
                   ->execute([':id' => $postId]);
                setFlash('success', 'Post deleted.');
            }
        } else {
            setFlash('danger', 'Cannot delete this post.');
        }
    }

    // ── Admin: pin / lock ──────────────────────────────────────
    if ($isAdmin && $action === 'toggle_pin') {
        $db->prepare('UPDATE forum_topics SET is_pinned = NOT is_pinned WHERE id=:id')
           ->execute([':id' => $topicId]);
    }
    if ($isAdmin && $action === 'toggle_lock') {
        $db->prepare('UPDATE forum_topics SET is_locked = NOT is_locked WHERE id=:id')
           ->execute([':id' => $topicId]);
    }
    if ($isAdmin && $action === 'move_topic') {
        $newCat = (int)($_POST['new_category_id'] ?? 0);
        if ($newCat > 0 && $newCat !== (int)$topic['category_id']) {
            $db->prepare('UPDATE forum_topics SET category_id=:cid WHERE id=:id')
               ->execute([':cid' => $newCat, ':id' => $topicId]);
        }
    }

    header('Location: ' . BASE_URL . '/pages/forum_topic.php?id=' . $topicId . '&page=' . $page);
    exit;
}

// ── Fetch posts for this page ──────────────────────────────────
$posts     = getPostsByTopic($topicId, $page);
$likeMap   = getLikesForTopic($topicId, $userId);
// Re-fetch topic (view count may have changed)
$topic     = getTopicById($topicId);

// Post number offset
$postOffset = ($page - 1) * FORUM_POSTS_PER_PAGE;

$pageTitle = htmlspecialchars($topic['title'], ENT_QUOTES) . ' — Forum';
require_once ROOT_PATH . '/includes/header.php';
?>

<style>
.forum-post { border-bottom: 1px solid #e9ecef; }
.forum-post:last-child { border-bottom: none; }
.forum-post-user { width: 130px; min-width: 130px; }
@media (max-width: 575px) {
  .forum-post-user { width: 80px; min-width: 80px; }
  .forum-post-user .user-meta { display: none; }
}
.post-body { white-space: pre-wrap; word-break: break-word; line-height: 1.7; }
.quote-block {
  border-left: 3px solid #0d6efd;
  background: #f0f4ff;
  padding: .6rem 1rem;
  border-radius: 0 6px 6px 0;
  margin-bottom: 1rem;
  font-size: .9rem;
}
.post-deleted { color: #aaa; font-style: italic; }
.forum-link { color: #0d6efd; }
.like-btn.liked { color: #0d6efd; border-color: #0d6efd; background: #e8f0fe; }
</style>

<!-- Breadcrumb -->
<div class="bg-light border-bottom py-2">
  <div class="container">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0 small">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/pages/forum.php">Forum</a></li>
        <li class="breadcrumb-item">
          <a href="<?= BASE_URL ?>/pages/forum_category.php?id=<?= $topic['category_id'] ?>">
            <?= htmlspecialchars($topic['category_name'], ENT_QUOTES) ?>
          </a>
        </li>
        <li class="breadcrumb-item active text-truncate" style="max-width:260px">
          <?= htmlspecialchars($topic['title'], ENT_QUOTES) ?>
        </li>
      </ol>
    </nav>
  </div>
</div>

<div class="container py-4">

  <?= renderFlash() ?>

  <!-- Topic header -->
  <div class="d-flex align-items-start justify-content-between flex-wrap gap-3 mb-3">
    <div>
      <h3 class="fw-bold mb-1">
        <?php if ($topic['is_pinned']): ?>
          <i class="bi bi-pin-angle-fill text-warning me-1"></i>
        <?php endif; ?>
        <?php if ($topic['is_locked']): ?>
          <i class="bi bi-lock-fill text-secondary me-1"></i>
        <?php endif; ?>
        <?= htmlspecialchars($topic['title'], ENT_QUOTES) ?>
      </h3>
      <div class="text-muted small">
        <i class="bi bi-eye me-1"></i><?= number_format((int)$topic['views']) ?> views
        &middot;
        <i class="bi bi-chat me-1"></i><?= number_format(max(0, (int)$topic['reply_count'])) ?> replies
        &middot; Page <?= $page ?> of <?= max(1, $totalPages) ?>
      </div>
    </div>

    <!-- Admin controls -->
    <?php if ($isAdmin): ?>
    <div class="d-flex gap-1 flex-wrap">
      <form method="post" class="d-inline">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="toggle_pin">
        <button class="btn btn-sm <?= $topic['is_pinned'] ? 'btn-warning' : 'btn-outline-warning' ?>">
          <i class="bi bi-pin-angle<?= $topic['is_pinned'] ? '-fill' : '' ?> me-1"></i>
          <?= $topic['is_pinned'] ? 'Unpin' : 'Pin' ?>
        </button>
      </form>
      <form method="post" class="d-inline">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="toggle_lock">
        <button class="btn btn-sm <?= $topic['is_locked'] ? 'btn-secondary' : 'btn-outline-secondary' ?>">
          <i class="bi bi-lock<?= $topic['is_locked'] ? '-fill' : '' ?> me-1"></i>
          <?= $topic['is_locked'] ? 'Unlock' : 'Lock' ?>
        </button>
      </form>
      <!-- Move topic -->
      <?php $allCats = getAllForumCategories(); ?>
      <?php if (count($allCats) > 1): ?>
      <div class="dropdown">
        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
          <i class="bi bi-arrows-move me-1"></i>Move
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <?php foreach ($allCats as $cat):
            if ($cat['id'] == $topic['category_id']) continue; ?>
            <li>
              <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action"          value="move_topic">
                <input type="hidden" name="new_category_id" value="<?= $cat['id'] ?>">
                <button class="dropdown-item small">→ <?= htmlspecialchars($cat['name'], ENT_QUOTES) ?></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Locked banner -->
  <?php if ($topic['is_locked']): ?>
    <div class="alert alert-secondary d-flex align-items-center gap-2 mb-3">
      <i class="bi bi-lock-fill"></i>
      <div>This topic is <strong>locked</strong>. No new replies can be posted.</div>
    </div>
  <?php endif; ?>

  <!-- Pagination top -->
  <?php if ($totalPages > 1): ?>
    <div class="mb-3">
      <?= forumPagination($page, $totalPages, $pageUrl) ?>
    </div>
  <?php endif; ?>

  <!-- ── Posts ──────────────────────────────────────────────── -->
  <div class="card shadow-sm overflow-hidden mb-4">
    <?php foreach ($posts as $pIdx => $post):
      $postNum     = $postOffset + $pIdx + 1;
      $likeInfo    = $likeMap[(int)$post['id']] ?? ['count' => 0, 'liked' => false];
      $isOwnPost   = (int)$post['user_id'] === $userId;
      $postAge     = time() - strtotime($post['created_at']);
      $canEdit     = !$post['is_deleted'] && ($isAdmin || ($isOwnPost && $postAge < 1800));
      $canDelete   = !$post['is_deleted'] && ($isAdmin || ($isOwnPost && $postAge < 1800));
      $avatarUrl   = userAvatarUrl([
          'first_name'      => $post['first_name'],
          'last_name'       => $post['last_name'],
          'profile_picture' => $post['profile_picture'] ?? null,
      ]);
    ?>
    <div class="forum-post d-flex gap-0" id="post-<?= $post['id'] ?>">

      <!-- ── Left: user info ────────────────────────────── -->
      <div class="forum-post-user flex-shrink-0 border-end bg-light p-3 text-center">
        <a href="#">
          <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES) ?>"
               alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover;border:2px solid #dee2e6">
        </a>
        <div class="fw-semibold mt-2" style="font-size:.8rem;word-break:break-word">
          <?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name'], ENT_QUOTES) ?>
        </div>
        <div class="user-meta mt-1">
          <?= forumRoleBadge($post['user_role']) ?>
          <div class="text-muted mt-1" style="font-size:.68rem">
            Posts: <?= number_format((int)$post['user_post_count']) ?>
          </div>
          <div class="text-muted" style="font-size:.68rem">
            <?= date('M Y', strtotime($post['user_joined'])) ?>
          </div>
        </div>
      </div>

      <!-- ── Right: post content ────────────────────────── -->
      <div class="flex-grow-1 p-3" style="min-width:0">

        <!-- Post meta bar -->
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-1">
          <div class="text-muted small">
            <span class="text-muted fw-semibold">#<?= $postNum ?></span>
            &middot;
            <span title="<?= date('d M Y H:i', strtotime($post['created_at'])) ?>">
              <?= timeAgo($post['created_at']) ?>
            </span>
            <?php if ($post['edited_at']): ?>
              <span class="text-muted ms-1" style="font-size:.72rem">
                (edited <?= timeAgo($post['edited_at']) ?>)
              </span>
            <?php endif; ?>
          </div>
          <a href="#post-<?= $post['id'] ?>" class="text-muted" style="font-size:.75rem">¶</a>
        </div>

        <!-- Quoted post -->
        <?php if (!$post['is_deleted'] && $post['quote_post_id'] && $post['quote_body']): ?>
          <div class="quote-block mb-3">
            <div class="text-muted fw-semibold mb-1" style="font-size:.75rem">
              <i class="bi bi-quote me-1"></i>
              <?= htmlspecialchars($post['quote_first'] . ' ' . $post['quote_last'], ENT_QUOTES) ?> wrote:
            </div>
            <div style="max-height:100px;overflow:hidden">
              <?= nl2br(htmlspecialchars(mb_strimwidth($post['quote_body'], 0, 300, '…'), ENT_QUOTES)) ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- Post body -->
        <?php if ($post['is_deleted']): ?>
          <div class="post-deleted py-3">
            <i class="bi bi-trash me-1"></i>[This post has been deleted]
          </div>
        <?php else: ?>
          <div class="post-body"><?= formatPostBody($post['body']) ?></div>
        <?php endif; ?>

        <!-- Actions bar -->
        <?php if (!$post['is_deleted']): ?>
        <div class="d-flex align-items-center gap-2 mt-3 pt-2 border-top flex-wrap">

          <!-- Like button -->
          <button class="btn btn-sm btn-outline-secondary like-btn <?= $likeInfo['liked'] ? 'liked' : '' ?>"
                  data-post-id="<?= $post['id'] ?>"
                  data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
            <i class="bi bi-hand-thumbs-up<?= $likeInfo['liked'] ? '-fill' : '' ?>"></i>
            <span class="like-count"><?= $likeInfo['count'] ?></span>
          </button>

          <!-- Quote reply -->
          <?php if (!$topic['is_locked'] || $isAdmin): ?>
            <button class="btn btn-sm btn-outline-secondary quote-btn"
                    data-post-id="<?= $post['id'] ?>"
                    data-author="<?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name'], ENT_QUOTES) ?>"
                    data-body="<?= htmlspecialchars(mb_strimwidth($post['body'], 0, 200, '…'), ENT_QUOTES) ?>">
              <i class="bi bi-reply me-1"></i>Quote
            </button>
          <?php endif; ?>

          <!-- Edit / Delete -->
          <?php if ($canEdit): ?>
            <button class="btn btn-sm btn-outline-secondary edit-btn ms-auto"
                    data-post-id="<?= $post['id'] ?>"
                    data-body="<?= htmlspecialchars($post['body'], ENT_QUOTES) ?>">
              <i class="bi bi-pencil me-1"></i>Edit
            </button>
          <?php endif; ?>
          <?php if ($canDelete): ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Delete this post?')">
              <?= csrfField() ?>
              <input type="hidden" name="action"  value="delete_post">
              <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
              <button class="btn btn-sm btn-outline-danger">
                <i class="bi bi-trash me-1"></i>Delete
              </button>
            </form>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Inline edit form (hidden until Edit clicked) -->
        <?php if ($canEdit): ?>
        <div class="edit-form mt-3 d-none" id="edit-form-<?= $post['id'] ?>">
          <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action"  value="edit_post">
            <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
            <textarea name="body" class="form-control mb-2" rows="5"><?= htmlspecialchars($post['body'], ENT_QUOTES) ?></textarea>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-check-lg me-1"></i>Save
              </button>
              <button type="button" class="btn btn-outline-secondary btn-sm cancel-edit"
                      data-post-id="<?= $post['id'] ?>">Cancel</button>
            </div>
          </form>
        </div>
        <?php endif; ?>

      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Pagination bottom -->
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <?= forumPagination($page, $totalPages, $pageUrl) ?>
    <div class="text-muted small">
      <?= number_format(max(0, (int)$topic['reply_count'])) ?> replies &middot;
      <?= number_format((int)$topic['views']) ?> views
    </div>
  </div>

  <!-- ── Reply form ─────────────────────────────────────────── -->
  <?php if (!$topic['is_locked'] || $isAdmin): ?>
  <div class="card shadow-sm" id="reply-form">
    <div class="card-header bg-white py-3">
      <h6 class="fw-bold mb-0"><i class="bi bi-reply-fill me-2"></i>Post a Reply</h6>
    </div>
    <div class="card-body">
      <!-- Quoted post preview (shown when Quote button clicked) -->
      <div id="quote-preview" class="quote-block mb-3 d-none">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted fw-semibold mb-1" style="font-size:.75rem">
              <i class="bi bi-quote me-1"></i><span id="quote-author"></span> wrote:
            </div>
            <div id="quote-text" style="font-size:.9rem"></div>
          </div>
          <button type="button" class="btn-close btn-sm ms-2" id="clear-quote"></button>
        </div>
      </div>

      <form method="post" id="reply-form-el">
        <?= csrfField() ?>
        <input type="hidden" name="action"        value="reply">
        <input type="hidden" name="quote_post_id" id="quote_post_id" value="">
        <div class="mb-3">
          <textarea name="body" id="reply-textarea" class="form-control" rows="6" required
                    placeholder="Write your reply here..."
                    <?= ($topic['is_locked'] && !$isAdmin) ? 'disabled' : '' ?>></textarea>
        </div>
        <div class="d-flex gap-2 align-items-center">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-send me-1"></i>Post Reply
          </button>
          <span class="text-muted small ms-auto">
            <i class="bi bi-info-circle me-1"></i>URLs are auto-linked. Be respectful.
          </span>
        </div>
      </form>
    </div>
  </div>
  <div id="bottom"></div>
  <?php else: ?>
    <div class="alert alert-secondary text-center">
      <i class="bi bi-lock-fill me-1"></i>This topic is locked — no new replies.
    </div>
  <?php endif; ?>

</div>

<script>
// ── Like button ────────────────────────────────────────────────
document.querySelectorAll('.like-btn').forEach(function(btn) {
  btn.addEventListener('click', function() {
    var postId = btn.dataset.postId;
    var csrf   = btn.dataset.csrf;
    var fd     = new FormData();
    fd.append('post_id',    postId);
    fd.append('csrf_token', csrf);

    fetch('<?= BASE_URL ?>/api/forum_like.php', {method:'POST', body:fd})
      .then(function(r) { return r.json(); })
      .then(function(data) {
        if (!data.success) return;
        btn.querySelector('.like-count').textContent = data.count;
        var icon = btn.querySelector('i');
        if (data.liked) {
          btn.classList.add('liked');
          icon.className = 'bi bi-hand-thumbs-up-fill';
        } else {
          btn.classList.remove('liked');
          icon.className = 'bi bi-hand-thumbs-up';
        }
      });
  });
});

// ── Quote button ───────────────────────────────────────────────
var quotePostId  = document.getElementById('quote_post_id');
var quotePreview = document.getElementById('quote-preview');
var quoteAuthor  = document.getElementById('quote-author');
var quoteText    = document.getElementById('quote-text');
var clearQuote   = document.getElementById('clear-quote');
var textarea     = document.getElementById('reply-textarea');

document.querySelectorAll('.quote-btn').forEach(function(btn) {
  btn.addEventListener('click', function() {
    if (!quotePostId) return;
    quotePostId.value      = btn.dataset.postId;
    quoteAuthor.textContent = btn.dataset.author;
    quoteText.textContent  = btn.dataset.body;
    quotePreview.classList.remove('d-none');
    textarea.focus();
    document.getElementById('reply-form').scrollIntoView({behavior:'smooth', block:'start'});
  });
});

if (clearQuote) {
  clearQuote.addEventListener('click', function() {
    quotePostId.value = '';
    quotePreview.classList.add('d-none');
  });
}

// ── Inline edit ────────────────────────────────────────────────
document.querySelectorAll('.edit-btn').forEach(function(btn) {
  btn.addEventListener('click', function() {
    var postId  = btn.dataset.postId;
    var form    = document.getElementById('edit-form-' + postId);
    var bodyDiv = btn.closest('.flex-grow-1').querySelector('.post-body');
    if (form) {
      form.classList.toggle('d-none');
      if (bodyDiv) bodyDiv.classList.toggle('d-none');
    }
  });
});

document.querySelectorAll('.cancel-edit').forEach(function(btn) {
  btn.addEventListener('click', function() {
    var postId  = btn.dataset.postId;
    var form    = document.getElementById('edit-form-' + postId);
    var bodyDiv = btn.closest('.flex-grow-1').querySelector('.post-body');
    if (form) {
      form.classList.add('d-none');
      if (bodyDiv) bodyDiv.classList.remove('d-none');
    }
  });
});
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
