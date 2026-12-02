<?php
require_once dirname(__DIR__) . '/config/app.php';

if (isLoggedIn()) {
    redirect(BASE_URL . '/pages/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter your email and password.';
    } else {
        $result = attemptLogin($email, $password);

        if ($result['ok']) {
            if (!empty($result['two_fa_required'])) {
                redirect(BASE_URL . '/pages/verify_2fa.php');
            }
            if (!empty($result['must_change_password'])) {
                redirect(BASE_URL . '/pages/first_login_setup.php');
            }
            $role = $result['role'];
            if ($role === 'admin') {
                redirect(BASE_URL . '/admin/');
            } elseif ($role === 'financial_secretary') {
                redirect(BASE_URL . '/financial/');
            } else {
                redirect(BASE_URL . '/pages/dashboard.php');
            }
        } elseif (($result['error'] ?? '') === 'email_not_verified') {
            $_SESSION['resend_verify_user_id'] = $result['user_id'];
            $error = 'email_not_verified';
        } else {
            $error = $result['error'];
        }
    }
}

$pageTitle = 'Login';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-logo text-center w-100">
      <i class="bi bi-mortarboard-fill d-block"></i>
      <h3 class="fw-bold mt-2"><?= htmlspecialchars(getSetting('site_name'), ENT_QUOTES) ?></h3>
      <p class="text-muted small">Member Login</p>
    </div>

    <?= renderFlash() ?>

    <?php if ($error === 'email_not_verified'): ?>
      <div class="alert alert-warning">
        <strong>Email not verified.</strong> Please check your inbox for the verification link.
        <br>
        <a href="<?= BASE_URL ?>/pages/verify_email.php?resend=1" class="alert-link small">
          Resend verification email
        </a>
      </div>
    <?php elseif ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <form method="POST" novalidate>
      <?= csrfField() ?>

      <div class="mb-3">
        <label class="form-label">Email or Phone Number</label>
        <input type="text" name="email" class="form-control"
               value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?>"
               autofocus required>
      </div>

      <div class="mb-4">
        <label class="form-label">Password</label>
        <div class="input-group">
          <input type="password" name="password" id="pwd" class="form-control" required>
          <button type="button" class="btn btn-outline-secondary" onclick="togglePwd()">
            <i class="bi bi-eye" id="eye-icon"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-box-arrow-in-right me-2"></i>Login
      </button>

      <p class="text-center text-muted small mt-3 mb-0">
        <a href="<?= BASE_URL ?>/pages/forgot_password.php" class="text-muted">Forgot password?</a>
      </p>
    </form>

    <hr class="my-3">
    <p class="text-center text-muted small mb-0">
      Don't have an account?
      <a href="<?= BASE_URL ?>/pages/register.php" class="fw-semibold">Register here</a>
    </p>
  </div>
</div>

<script>
function togglePwd() {
  const input = document.getElementById('pwd');
  const icon  = document.getElementById('eye-icon');
  input.type  = input.type === 'password' ? 'text' : 'password';
  icon.className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
