<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/mailer.php';

if (isLoggedIn()) redirect(BASE_URL . '/pages/dashboard.php');

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $token = createPasswordResetToken($email);
        if ($token) {
            $stmt = getDB()->prepare('SELECT * FROM users WHERE email = :e LIMIT 1');
            $stmt->execute([':e' => $email]);
            $user = $stmt->fetch();
            if ($user) sendPasswordResetEmail($user, $token);
        }
        // Always show success to prevent email enumeration
        $success = 'If that email is registered, you will receive a password reset link shortly.';
    }
}

$pageTitle = 'Forgot Password';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-logo text-center w-100">
      <i class="bi bi-key-fill d-block" style="font-size:2.5rem;color:var(--primary)"></i>
      <h3 class="fw-bold mt-2">Forgot Password</h3>
      <p class="text-muted small">Enter your email and we'll send a reset link</p>
    </div>

    <?php if ($success): ?>
      <div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES) ?></div>
      <p class="text-center small mt-3">
        <a href="<?= BASE_URL ?>/pages/login.php" class="fw-semibold">Back to Login</a>
      </p>
    <?php else: ?>
      <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
      <?php endif; ?>

      <form method="POST" novalidate>
        <?= csrfField() ?>
        <div class="mb-3">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" autofocus required
                 value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?>">
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
          <i class="bi bi-envelope me-2"></i>Send Reset Link
        </button>
      </form>

      <p class="text-center text-muted small mt-4 mb-0">
        Remembered it?
        <a href="<?= BASE_URL ?>/pages/login.php" class="fw-semibold">Log in</a>
      </p>
    <?php endif; ?>
  </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
