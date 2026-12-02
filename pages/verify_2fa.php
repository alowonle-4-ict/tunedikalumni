<?php
require_once dirname(__DIR__) . '/config/app.php';

if (isLoggedIn()) redirect(BASE_URL . '/pages/dashboard.php');

$pendingId = $_SESSION['two_fa_user_id'] ?? null;
if (!$pendingId) {
    redirect(BASE_URL . '/pages/login.php');
}

$stmt = getDB()->prepare('SELECT * FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
$stmt->execute([':id' => $pendingId]);
$user = $stmt->fetch();
if (!$user) redirect(BASE_URL . '/pages/login.php');

function completeLogin(array $user, string $auditAction, string $auditMessage): void
{
    unset($_SESSION['two_fa_user_id']);
    session_regenerate_id(true);
    $_SESSION['user_id']      = (int)$user['id'];
    $_SESSION['user_role']    = $user['role'];
    $_SESSION['user_name']    = $user['first_name'];
    $_SESSION['logged_in_at'] = time();
    auditLog($auditAction, $auditMessage, (int)$user['id']);
    checkAndExpireMembership((int)$user['id']);

    if ($user['role'] === 'admin') redirect(BASE_URL . '/admin/');
    elseif ($user['role'] === 'financial_secretary') redirect(BASE_URL . '/financial/');
    else redirect(BASE_URL . '/pages/dashboard.php');
}

// Email-based 2FA has been retired. Anyone still flagged for it (pre-migration stragglers)
// is auto-disabled and let straight through rather than being locked out.
if (empty($user['totp_secret'])) {
    getDB()->prepare('UPDATE users SET two_fa_enabled = 0 WHERE id = :id')
           ->execute([':id' => $user['id']]);
    setFlash('info', 'Email-based 2FA has been retired. You have been logged in — set up an authenticator app from your dashboard to re-enable 2FA.');
    completeLogin($user, 'login', '2FA auto-disabled (email 2FA retired)');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $code = trim($_POST['code'] ?? '');
    if (verifyTotpCode($user['totp_secret'], $code)) {
        completeLogin($user, 'login_2fa', '2FA login completed (authenticator app)');
    } else {
        $error = 'Invalid code. Check your authenticator app and try again.';
    }
}

$pageTitle = 'Two-Factor Verification';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-logo text-center w-100">
      <i class="bi bi-shield-check d-block" style="font-size:2.5rem;color:var(--primary)"></i>
      <h3 class="fw-bold mt-2">Verify Your Identity</h3>
      <p class="text-muted small">Enter the 6-digit code from your authenticator app</p>
    </div>

    <?= renderFlash() ?>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <form method="POST" novalidate>
      <?= csrfField() ?>
      <div class="mb-4">
        <label class="form-label fw-semibold">Verification Code</label>
        <input type="text" name="code" class="form-control text-center fw-bold"
               style="font-size:1.5rem;letter-spacing:6px"
               maxlength="6" pattern="[0-9]{6}" autofocus required
               placeholder="000000">
        <div class="form-text">Open your authenticator app for the current code.</div>
      </div>
      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mb-3">
        <i class="bi bi-check-circle me-2"></i>Verify & Login
      </button>
    </form>

    <p class="text-center text-muted small mt-3 mb-0">
      <a href="<?= BASE_URL ?>/pages/logout.php">Cancel & return to login</a>
    </p>
  </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
