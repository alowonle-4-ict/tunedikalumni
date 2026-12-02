<?php
require_once dirname(__DIR__) . '/config/app.php';
requireAdmin();
require_once ROOT_PATH . '/includes/mailer.php';

$pageTitle = 'Bulk Email';
$activeNav = 'bulk_email';

$db = getDB();

// ── POST: send emails ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $subject  = trim($_POST['subject']  ?? '');
    $body     = trim($_POST['body']     ?? '');
    $audience = $_POST['audience']      ?? 'all_members';
    $errors   = [];

    if (empty($subject)) $errors[] = 'Subject is required.';
    if (empty($body))    $errors[] = 'Message body is required.';

    if (empty($errors)) {
        // Build recipient list
        $recipients = [];

        switch ($audience) {
            case 'active_members':
                $recipients = $db->query(
                    'SELECT u.id, u.first_name, u.last_name, u.email
                     FROM users u
                     JOIN memberships m ON m.user_id = u.id
                     WHERE m.status = "active" AND u.is_active = 1'
                )->fetchAll();
                break;

            case 'unpaid_members':
                $recipients = $db->query(
                    'SELECT u.id, u.first_name, u.last_name, u.email
                     FROM users u
                     LEFT JOIN memberships m ON m.user_id = u.id AND m.status = "active"
                     WHERE u.role = "member" AND u.is_active = 1 AND m.id IS NULL'
                )->fetchAll();
                break;

            case 'expiring_30':
                $recipients = $db->query(
                    'SELECT u.id, u.first_name, u.last_name, u.email
                     FROM users u
                     JOIN memberships m ON m.user_id = u.id
                     WHERE m.status = "active"
                       AND m.membership_expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                       AND u.is_active = 1'
                )->fetchAll();
                break;

            case 'all_members':
            default:
                $recipients = $db->query(
                    'SELECT id, first_name, last_name, email
                     FROM users
                     WHERE role = "member" AND is_active = 1'
                )->fetchAll();
                break;
        }

        if (empty($recipients)) {
            setFlash('warning', 'No recipients found for the selected audience.');
            redirect(BASE_URL . '/admin/bulk_email.php');
        }

        $sent   = 0;
        $failed = 0;
        $siteName = getSetting('site_name', 'TUNEDIK Alumni');

        foreach ($recipients as $user) {
            $mail = buildMailer();
            if (!$mail) {
                $failed = count($recipients);
                break;
            }
            try {
                $firstName   = htmlspecialchars($user['first_name'], ENT_QUOTES);
                $personBody  = str_replace(
                    ['{first_name}', '{last_name}', '{email}'],
                    [htmlspecialchars($user['first_name'], ENT_QUOTES),
                     htmlspecialchars($user['last_name'],  ENT_QUOTES),
                     htmlspecialchars($user['email'],      ENT_QUOTES)],
                    $body
                );

                $htmlBody = emailWrapper($subject, '
                    <p style="color:#333;font-size:16px;">Dear <strong>' . $firstName . '</strong>,</p>
                    <div style="color:#555;line-height:1.7">' . nl2br(htmlspecialchars($personBody, ENT_QUOTES)) . '</div>
                    <p style="margin-top:24px;color:#555;">Best regards,<br><strong>' . $siteName . ' Team</strong></p>
                ');

                $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body    = $htmlBody;
                $mail->AltBody = strip_tags($personBody);
                $mail->send();
                $sent++;
            } catch (\Exception $e) {
                error_log('Bulk email failed for ' . $user['email'] . ': ' . $e->getMessage());
                $failed++;
            }
        }

        auditLog('bulk_email', "Sent \"{$subject}\" to {$sent} member(s), {$failed} failed");
        $msg = "Email sent to <strong>{$sent}</strong> member(s).";
        if ($failed) $msg .= " <strong>{$failed}</strong> failed (check error log).";
        setFlash($failed ? 'warning' : 'success', $msg);
        redirect(BASE_URL . '/admin/bulk_email.php');
    }
}

require_once __DIR__ . '/includes/admin_header.php';

// Counts for audience selector labels
$counts = [
    'all_members'    => (int)$db->query('SELECT COUNT(*) FROM users WHERE role="member" AND is_active=1')->fetchColumn(),
    'active_members' => (int)$db->query('SELECT COUNT(*) FROM memberships WHERE status="active"')->fetchColumn(),
    'unpaid_members' => (int)$db->query(
        'SELECT COUNT(*) FROM users u LEFT JOIN memberships m ON m.user_id=u.id AND m.status="active"
         WHERE u.role="member" AND u.is_active=1 AND m.id IS NULL'
    )->fetchColumn(),
    'expiring_30'    => (int)$db->query(
        'SELECT COUNT(*) FROM memberships WHERE status="active"
         AND membership_expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)'
    )->fetchColumn(),
];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="fw-bold mb-1"><i class="bi bi-envelope-fill me-2 text-primary"></i>Bulk Email</h4>
    <p class="text-muted small mb-0">Compose and send an email to a group of members.</p>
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
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>

          <!-- Audience -->
          <div class="mb-4">
            <label class="form-label fw-semibold">Send To <span class="text-danger">*</span></label>
            <div class="row g-2">
              <?php
              $audienceOptions = [
                  'all_members'    => ['label' => 'All Members',           'icon' => 'bi-people-fill',       'color' => 'primary'],
                  'active_members' => ['label' => 'Active Members only',   'icon' => 'bi-patch-check-fill',  'color' => 'success'],
                  'unpaid_members' => ['label' => 'Unpaid Members only',   'icon' => 'bi-exclamation-circle','color' => 'warning'],
                  'expiring_30'    => ['label' => 'Expiring in 30 days',   'icon' => 'bi-clock-history',     'color' => 'danger'],
              ];
              $selectedAudience = $_POST['audience'] ?? 'all_members';
              foreach ($audienceOptions as $val => $opt):
              ?>
              <div class="col-sm-6">
                <label class="audience-card w-100 <?= $selectedAudience === $val ? 'selected' : '' ?>">
                  <input type="radio" name="audience" value="<?= $val ?>"
                         <?= $selectedAudience === $val ? 'checked' : '' ?> class="d-none audience-radio">
                  <div class="border rounded p-3 d-flex align-items-center gap-3 cursor-pointer audience-option">
                    <i class="bi <?= $opt['icon'] ?> text-<?= $opt['color'] ?> fs-4"></i>
                    <div>
                      <div class="fw-semibold small"><?= $opt['label'] ?></div>
                      <div class="text-muted" style="font-size:.75rem"><?= $counts[$val] ?> recipient(s)</div>
                    </div>
                  </div>
                </label>
              </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Subject -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Subject <span class="text-danger">*</span></label>
            <input type="text" name="subject" class="form-control" maxlength="200" required
                   value="<?= htmlspecialchars($_POST['subject'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. Important Update from TUNEDIK Alumni">
          </div>

          <!-- Body -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
            <textarea name="body" class="form-control" rows="10" required
                      placeholder="Write your message here...&#10;&#10;You can personalise with: {first_name}, {last_name}, {email}"><?= htmlspecialchars($_POST['body'] ?? '', ENT_QUOTES) ?></textarea>
            <div class="form-text">
              Use <code>{first_name}</code>, <code>{last_name}</code>, <code>{email}</code> as personalisation tokens.
            </div>
          </div>

          <div class="alert alert-warning py-2 small">
            <i class="bi bi-exclamation-triangle me-1"></i>
            This will send a real email to each recipient. Double-check your audience and content before sending.
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"
                    onclick="return confirm('Send this email to all selected recipients?')">
              <i class="bi bi-send me-1"></i>Send Email
            </button>
            <a href="<?= BASE_URL ?>/admin/" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Sidebar tips -->
  <div class="col-lg-4 mt-4 mt-lg-0">
    <div class="card border-0 bg-light shadow-sm">
      <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-lightbulb me-1 text-warning"></i>Tips</h6>
        <ul class="small text-muted ps-3 mb-0">
          <li class="mb-2">Use <strong>{first_name}</strong> to greet each member by name.</li>
          <li class="mb-2">Emails are sent one at a time — large lists may take a moment.</li>
          <li class="mb-2">Failed sends are logged in the server error log.</li>
          <li class="mb-2">For urgent alerts, also use <a href="<?= BASE_URL ?>/admin/broadcast.php">Broadcast Notification</a> for instant in-app delivery.</li>
          <li>Make sure SMTP is configured in <a href="<?= BASE_URL ?>/admin/settings.php#smtp">Settings → SMTP</a>.</li>
        </ul>
      </div>
    </div>

    <!-- Recent bulk emails -->
    <?php
      $recentEmails = $db->query(
          "SELECT description, created_at FROM audit_log
           WHERE action = 'bulk_email'
           ORDER BY created_at DESC LIMIT 5"
      )->fetchAll();
    ?>
    <?php if ($recentEmails): ?>
    <div class="card shadow-sm mt-3">
      <div class="card-header bg-white py-2">
        <span class="fw-semibold small">Recent Sends</span>
      </div>
      <ul class="list-group list-group-flush">
        <?php foreach ($recentEmails as $r): ?>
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

<style>
.audience-option  { cursor:pointer; transition:border-color .15s,background .15s; }
.audience-card.selected .audience-option { border-color: var(--bs-primary) !important; background:#f0f7ff; }
.audience-option:hover { border-color:#adb5bd !important; }
</style>
<script>
document.querySelectorAll('.audience-radio').forEach(function(radio) {
    radio.addEventListener('change', function() {
        document.querySelectorAll('.audience-card').forEach(function(c) { c.classList.remove('selected'); });
        this.closest('.audience-card').classList.add('selected');
    });
});
document.querySelectorAll('.audience-option').forEach(function(opt) {
    opt.addEventListener('click', function() {
        this.closest('.audience-card').querySelector('.audience-radio').checked = true;
        document.querySelectorAll('.audience-card').forEach(function(c) { c.classList.remove('selected'); });
        this.closest('.audience-card').classList.add('selected');
    });
});
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
