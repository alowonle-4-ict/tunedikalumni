<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/mailer.php';

$db = getDB();

// ── Resend verification email ────────────────────────────────
if (isset($_GET['resend'])) {
    $userId = (int)($_SESSION['resend_verify_user_id'] ?? 0);
    if (!$userId) {
        setFlash('danger', 'Session expired. Please try logging in again.');
        redirect(BASE_URL . '/pages/login.php');
    }

    $user = getUserById($userId);
    if (!$user || (int)($user['email_verified'] ?? 1) === 1) {
        setFlash('info', 'Your email is already verified. Please log in.');
        redirect(BASE_URL . '/pages/login.php');
    }

    // Regenerate token
    $token = bin2hex(random_bytes(32));
    $db->prepare(
        'INSERT INTO email_verifications (user_id, token, expires_at)
         VALUES (:uid, :tok, DATE_ADD(NOW(), INTERVAL 24 HOUR))
         ON DUPLICATE KEY UPDATE token = :tok2, expires_at = DATE_ADD(NOW(), INTERVAL 24 HOUR)'
    )->execute([':uid' => $userId, ':tok' => $token, ':tok2' => $token]);

    sendVerificationEmail($user, $token);
    setFlash('success', 'Verification email resent. Please check your inbox.');
    redirect(BASE_URL . '/pages/login.php');
}

// ── Verify token ─────────────────────────────────────────────
$token = trim($_GET['token'] ?? '');

if (empty($token)) {
    setFlash('danger', 'Invalid verification link.');
    redirect(BASE_URL . '/pages/login.php');
}

$stmt = $db->prepare(
    'SELECT ev.*, u.first_name, u.last_name, u.email
     FROM email_verifications ev
     JOIN users u ON u.id = ev.user_id
     WHERE ev.token = :tok
     LIMIT 1'
);
$stmt->execute([':tok' => $token]);
$row = $stmt->fetch();

if (!$row) {
    setFlash('danger', 'This verification link is invalid or has already been used.');
    redirect(BASE_URL . '/pages/login.php');
}

if (strtotime($row['expires_at']) < time()) {
    // Delete expired token so user must request a new one
    $db->prepare('DELETE FROM email_verifications WHERE token = :tok')->execute([':tok' => $token]);
    $_SESSION['resend_verify_user_id'] = (int)$row['user_id'];
    setFlash('warning', 'This verification link has expired. <a href="' . BASE_URL . '/pages/verify_email.php?resend=1" class="alert-link">Click here to resend.</a>');
    redirect(BASE_URL . '/pages/login.php');
}

// Mark email as verified and delete the token
$db->prepare('UPDATE users SET email_verified = 1 WHERE id = :id')->execute([':id' => $row['user_id']]);
$db->prepare('DELETE FROM email_verifications WHERE token = :tok')->execute([':tok' => $token]);
unset($_SESSION['resend_verify_user_id']);

// Send welcome email now that they're verified
$user = getUserById((int)$row['user_id']);
sendWelcomeEmail($user);

setFlash('success', 'Your email has been verified! You can now log in.');
redirect(BASE_URL . '/pages/login.php');
