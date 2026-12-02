<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/forum_functions.php';

$categoryId = (int)($_GET['category_id'] ?? 0);
$category   = getForumCategoryById($categoryId);

if (!$category) {
    setFlash('danger', 'Category not found.');
    header('Location: ' . BASE_URL . '/pages/forum.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $title = trim($_POST['title'] ?? '');
    $body  = trim($_POST['body']  ?? '');

    if (mb_strlen($title) < 5)   $errors[] = 'Title must be at least 5 characters.';
    if (mb_strlen($title) > 255) $errors[] = 'Title must be under 255 characters.';
    if (mb_strlen($body)  < 10)  $errors[] = 'Post body must be at least 10 characters.';

    if (empty($errors)) {
        $db   = getDB();
        $slug = forumSlug($title);

        try {
            $db->beginTransaction();

            $db->prepare(
                'INSERT INTO forum_topics (category_id, user_id, title, slug, last_post_user_id)
                 VALUES (:cid, :uid, :t, :sl, :uid2)'
            )->execute([
                ':cid'  => $categoryId,
                ':uid'  => $userId,
                ':t'    => $title,
                ':sl'   => $slug,
                ':uid2' => $userId,
            ]);
            $topicId = (int)$db->lastInsertId();

            $db->prepare(
                'INSERT INTO forum_posts (topic_id, user_id, body) VALUES (:tid, :uid, :b)'
            )->execute([':tid' => $topicId, ':uid' => $userId, ':b' => $body]);

            $db->commit();
            header('Location: ' . BASE_URL . '/pages/forum_topic.php?id=' . $topicId);
            exit;
        } catch (PDOException $e) {
            $db->rollBack();
            $errors[] = 'Could not create topic. Please try again.';
            error_log('Forum new topic error: ' . $e->getMessage());
        }
    }
}

$pageTitle = 'New Topic — ' . htmlspecialchars($category['name'], ENT_QUOTES);
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="bg-light border-bottom py-2">
  <div class="container">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0 small">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/pages/forum.php">Forum</a></li>
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/pages/forum_category.php?id=<?= $categoryId ?>"><?= htmlspecialchars($category['name'], ENT_QUOTES) ?></a></li>
        <li class="breadcrumb-item active">New Topic</li>
      </ol>
    </nav>
  </div>
</div>

<div class="container py-4" style="max-width:760px">

  <h3 class="fw-bold mb-4">
    <i class="bi bi-pencil-square me-2 text-primary"></i>Start New Topic
    <span class="text-muted fs-6 fw-normal ms-2">in <?= htmlspecialchars($category['name'], ENT_QUOTES) ?></span>
  </h3>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <ul class="mb-0 ps-3">
        <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e, ENT_QUOTES) ?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="card shadow-sm">
    <div class="card-body p-4">
      <form method="post">
        <?= csrfField() ?>
        <div class="mb-3">
          <label class="form-label fw-semibold">Topic Title <span class="text-danger">*</span></label>
          <input type="text" name="title" class="form-control form-control-lg"
                 placeholder="Write a clear, descriptive title..."
                 value="<?= htmlspecialchars($_POST['title'] ?? '', ENT_QUOTES) ?>"
                 maxlength="255" required autofocus>
          <div class="form-text">5–255 characters. Be specific so others know what your topic is about.</div>
        </div>
        <div class="mb-4">
          <label class="form-label fw-semibold">Your Post <span class="text-danger">*</span></label>
          <textarea name="body" class="form-control" rows="10" required
                    placeholder="Share your thoughts, question or information here..."><?= htmlspecialchars($_POST['body'] ?? '', ENT_QUOTES) ?></textarea>
          <div class="form-text">URLs are automatically converted to clickable links.</div>
        </div>
        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-send me-1"></i>Post Topic
          </button>
          <a href="<?= BASE_URL ?>/pages/forum_category.php?id=<?= $categoryId ?>"
             class="btn btn-outline-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
