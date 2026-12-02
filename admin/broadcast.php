<?php
require_once dirname(__DIR__) . '/config/app.php';
requireAdmin();

$pageTitle = 'Broadcast Notification';
$activeNav = 'broadcast';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $title   = trim($_POST['title']   ?? '');
    $message = trim($_POST['message'] ?? '');
    $link    = trim($_POST['link']    ?? '');
    $type    = in_array($_POST['type'] ?? '', ['info','success','warning','danger'], true)
               ? $_POST['type'] : 'info';
    $audience = in_array($_POST['audience'] ?? '', ['all','member','financial_secretary','nec_member','admin'], true)
                ? $_POST['audience'] : 'all';

    $errors = [];
    if (empty($title))   $errors[] = 'Title is required.';
    if (empty($message)) $errors[] = 'Message is required.';

    if (empty($errors)) {
        $count = broadcastNotification($title, $message, $link, $type, $audience);
        auditLog('broadcast_notification', "Sent \"{$title}\" to {$count} user(s)");
        setFlash('success', "Notification sent to <strong>{$count}</strong> member(s).");
        redirect(BASE_URL . '/admin/broadcast.php');
    }
}

require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1"><i class="bi bi-broadcast me-2 text-primary"></i>Broadcast Notification</h4>
    <p class="text-muted small mb-0">Send an in-app notification to all or specific groups of members.</p>
  </div>
</div>

<?= renderFlash() ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $e): ?>
        <li><?= htmlspecialchars($e, ENT_QUOTES) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="row">
  <div class="col-lg-7">
    <div class="card shadow-sm">
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>

          <div class="mb-3">
            <label class="form-label fw-semibold">Title <span class="text-danger">*</span></label>
            <input type="text" name="title" class="form-control" maxlength="120" required
                   value="<?= htmlspecialchars($_POST['title'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. Annual General Meeting Reminder">
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
            <textarea name="message" class="form-control" rows="4" maxlength="500" required
                      placeholder="Full notification message..."><?= htmlspecialchars($_POST['message'] ?? '', ENT_QUOTES) ?></textarea>
            <div class="form-text">Max 500 characters.</div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Link <span class="text-muted fw-normal">(optional)</span></label>
            <input type="text" name="link" class="form-control"
                   value="<?= htmlspecialchars($_POST['link'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. /pages/events.php  (relative path or full URL)">
            <div class="form-text">If set, clicking the notification takes users to this page.</div>
          </div>

          <div class="row g-3 mb-4">
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Type</label>
              <select name="type" class="form-select">
                <?php foreach (['info' => 'Info (blue)', 'success' => 'Success (green)', 'warning' => 'Warning (yellow)', 'danger' => 'Alert (red)'] as $val => $label): ?>
                  <option value="<?= $val ?>" <?= (($_POST['type'] ?? 'info') === $val) ? 'selected' : '' ?>>
                    <?= $label ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Send To</label>
              <select name="audience" class="form-select">
                <option value="all"                 <?= (($_POST['audience'] ?? 'all') === 'all')                 ? 'selected' : '' ?>>All Members</option>
                <option value="member"              <?= (($_POST['audience'] ?? '') === 'member')              ? 'selected' : '' ?>>Regular Members only</option>
                <option value="financial_secretary" <?= (($_POST['audience'] ?? '') === 'financial_secretary') ? 'selected' : '' ?>>Financial Secretaries only</option>
                <option value="nec_member"          <?= (($_POST['audience'] ?? '') === 'nec_member')          ? 'selected' : '' ?>>NEC Members only</option>
              </select>
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-send me-1"></i>Send Notification
            </button>
            <a href="<?= BASE_URL ?>/admin/" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-5 mt-4 mt-lg-0">
    <div class="card shadow-sm border-0 bg-light">
      <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-info-circle me-1 text-primary"></i>How it works</h6>
        <ul class="small text-muted mb-0 ps-3">
          <li class="mb-2">Notifications appear in the bell icon in the top navigation bar for each member.</li>
          <li class="mb-2">The badge updates in real-time (polling every 60 seconds).</li>
          <li class="mb-2">Members can mark notifications as read from the dropdown.</li>
          <li class="mb-2">Use <strong>Warning</strong> or <strong>Alert</strong> types for urgent messages.</li>
          <li>Add a link to direct members to a relevant page (e.g. events, payments).</li>
        </ul>
      </div>
    </div>

    <!-- Recent broadcasts from audit log -->
    <?php
      $recent = getDB()->query(
          "SELECT description, created_at FROM audit_log
           WHERE action = 'broadcast_notification'
           ORDER BY created_at DESC LIMIT 5"
      )->fetchAll();
    ?>
    <?php if ($recent): ?>
      <div class="card shadow-sm mt-3">
        <div class="card-header bg-white py-2">
          <span class="fw-semibold small">Recent Broadcasts</span>
        </div>
        <ul class="list-group list-group-flush">
          <?php foreach ($recent as $r): ?>
            <li class="list-group-item py-2 small">
              <div class="text-truncate"><?= htmlspecialchars($r['description'], ENT_QUOTES) ?></div>
              <div class="text-muted" style="font-size:.72rem"><?= date('d M Y H:i', strtotime($r['created_at'])) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
