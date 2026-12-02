<?php
require_once dirname(__DIR__) . '/config/app.php';

if (isLoggedIn()) redirect(BASE_URL . '/pages/dashboard.php');

$token = trim($_GET['token'] ?? '');
$row   = $token ? validateResetToken($token) : null;

if (!$row) {
    setFlash('danger', 'This password reset link is invalid or has expired. Please request a new one.');
    redirect(BASE_URL . '/pages/forgot_password.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $pw  = $_POST['password']         ?? '';
    $pw2 = $_POST['password_confirm'] ?? '';

    if (strlen($pw) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($pw !== $pw2) {
        $error = 'Passwords do not match.';
    } else {
        if (consumeResetToken($token, $pw)) {
            auditLog('password_reset', 'Password reset via email token', (int)$row['user_id']);
            setFlash('success', 'Password updated successfully. Please log in with your new password.');
            redirect(BASE_URL . '/pages/login.php');
        } else {
            $error = 'Reset failed. The link may have already been used.';
        }
    }
}

$pageTitle = 'Reset Password';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-logo text-center w-100">
      <i class="bi bi-shield-lock-fill d-block" style="font-size:2.5rem;color:var(--primary)"></i>
      <h3 class="fw-bold mt-2">Set New Password</h3>
      <p class="text-muted small">Hello, <?= htmlspecialchars($row['first_name'], ENT_QUOTES) ?>. Choose a strong password.</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <form method="POST" novalidate>
      <?= csrfField() ?>
      <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES) ?>">

      <div class="mb-3">
        <label class="form-label">New Password</label>
        <div class="input-group">
          <input type="password" name="password" id="pwd" class="form-control"
                 minlength="8" required placeholder="Min. 8 characters">
          <button type="button" class="btn btn-outline-secondary"
                  onclick="this.previousElementSibling.type = this.previousElementSibling.type==='password'?'text':'password'">
            <i class="bi bi-eye"></i>
          </button>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label">Confirm New Password</label>
        <input type="password" name="password_confirm" class="form-control"
               required placeholder="Repeat password">
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-check-circle me-2"></i>Update Password
      </button>
    </form>
  </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
