<?php
/**
 * TUNEDIK — Authentication & Authorization
 */

// ═══════════════════════════════════════════════════════════════
// SESSION-BASED AUTH STATE
// ═══════════════════════════════════════════════════════════════

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function currentUserId(): ?int
{
    return $_SESSION['user_id'] ?? null;
}

function currentUser(): ?array
{
    static $user = null;

    if ($user !== null) {
        return $user;
    }

    $id = currentUserId();
    if (!$id) {
        return null;
    }

    $user = getUserById($id);
    return $user;
}

function currentRole(): string
{
    $user = currentUser();
    return $user['role'] ?? 'member';
}

function hasRole(string ...$roles): bool
{
    return in_array(currentRole(), $roles, true);
}

// ═══════════════════════════════════════════════════════════════
// LOGIN / LOGOUT
// ═══════════════════════════════════════════════════════════════

/**
 * Ensure the bulk-upload columns exist even if the migration .sql was never run by hand.
 */
function ensureBulkUploadSchema(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $db = getDB();
    try {
        $db->query('SELECT must_change_password FROM users LIMIT 0');
    } catch (\PDOException $e) {
        $db->exec("ALTER TABLE users MODIFY COLUMN email VARCHAR(255) NULL");
        $db->exec("ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_changed_at");
    }
}

/**
 * Attempt login. $login may be an email address, or — for accounts still pending
 * forced first-login setup — a phone number. Returns ['ok' => true] or ['ok' => false, 'error' => '...'].
 */
function attemptLogin(string $login, string $password): array
{
    ensureBulkUploadSchema();

    $login = trim($login);
    $ip    = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    // Rate limit: check both login identifier and IP
    if (isRateLimited($login) || isRateLimited($ip)) {
        return ['ok' => false, 'error' => 'Too many login attempts. Please wait 15 minutes before trying again.'];
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT * FROM users WHERE email = :login LIMIT 1');
    $stmt->execute([':login' => $login]);
    $user = $stmt->fetch();

    if (!$user) {
        // Phone-based login is only valid for accounts still pending first-login setup.
        // Once setup is complete, must_change_password = 0 and this stops matching,
        // so email becomes the only working login identifier — as intended.
        $stmt = $db->prepare('SELECT * FROM users WHERE phone = :login AND must_change_password = 1 LIMIT 1');
        $stmt->execute([':login' => $login]);
        $user = $stmt->fetch();
    }

    if (!$user || !password_verify($password, $user['password'])) {
        recordLoginAttempt($login);
        recordLoginAttempt($ip);
        return ['ok' => false, 'error' => 'Invalid email/phone or password.'];
    }

    if (!$user['is_active']) {
        if (!empty($user['suspension_reason'])) {
            return ['ok' => false, 'error' => 'Your account has been suspended. Please contact the administrator.'];
        }
        return ['ok' => false, 'error' => 'Your account is inactive. Please contact the administrator.'];
    }

    // Email verification check (only when feature is enabled)
    if (getSetting('require_email_verification', '0') === '1'
        && isset($user['email_verified']) && (int)$user['email_verified'] === 0) {
        return ['ok' => false, 'error' => 'email_not_verified', 'user_id' => (int)$user['id']];
    }

    // 2FA: if enabled for this user, don't fully log them in yet
    if (!empty($user['two_fa_enabled'])) {
        // Store pending user_id in session and signal 2FA required
        session_regenerate_id(true);
        $_SESSION['two_fa_user_id'] = (int)$user['id'];
        return ['ok' => true, 'two_fa_required' => true, 'role' => $user['role']];
    }

    // Regenerate session ID to prevent fixation
    session_regenerate_id(true);

    $_SESSION['user_id']      = (int)$user['id'];
    $_SESSION['user_role']    = $user['role'];
    $_SESSION['user_name']    = $user['first_name'];
    $_SESSION['logged_in_at'] = time();

    auditLog('login', 'User logged in', (int)$user['id']);

    if (!empty($user['must_change_password'])) {
        return ['ok' => true, 'must_change_password' => true, 'role' => $user['role']];
    }

    checkAndExpireMembership((int)$user['id']);

    // Lazy expiry reminder trigger — runs at most once per day, only on admin login
    if ($user['role'] === 'admin') {
        sendExpiryReminders();
    }

    return ['ok' => true, 'role' => $user['role']];
}

function logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }

    session_destroy();
}

// ═══════════════════════════════════════════════════════════════
// ROUTE GUARDS  (call at the top of protected pages)
// ═══════════════════════════════════════════════════════════════

function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlash('error', 'Please log in to access that page.');
        redirect(BASE_URL . '/pages/login.php');
    }

    // Invalidate session if password was changed after this session started
    $user = currentUser();
    if ($user && !empty($user['password_changed_at'])) {
        $loggedInAt = (int)($_SESSION['logged_in_at'] ?? 0);
        if (strtotime($user['password_changed_at']) > $loggedInAt) {
            logout();
            setFlash('warning', 'Your password was changed. Please log in again.');
            redirect(BASE_URL . '/pages/login.php');
        }
    }

    // Bulk-imported accounts must complete forced setup before accessing anything else
    if ($user && !empty($user['must_change_password'])) {
        $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if (!in_array($current, ['first_login_setup.php', 'logout.php'], true)) {
            redirect(BASE_URL . '/pages/first_login_setup.php');
        }
    }
}

function requireRole(string ...$allowedRoles): void
{
    requireLogin();

    if (!hasRole(...$allowedRoles)) {
        setFlash('error', 'You do not have permission to access that page.');
        redirect(BASE_URL . '/pages/dashboard.php');
    }
}

function requireAdmin(): void
{
    requireRole('admin');
}

function requireFinancialOrAdmin(): void
{
    requireRole('financial_secretary', 'admin');
}

function requireNecOrAdmin(): void
{
    requireRole('nec_member', 'admin');
}

// ═══════════════════════════════════════════════════════════════
// REGISTRATION
// ═══════════════════════════════════════════════════════════════

function registerUser(array $data): array
{
    $db = getDB();

    // Check duplicate email
    $stmt = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => trim($data['email'])]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'An account with that email already exists.'];
    }

    $hash = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);

    $requireVerification = getSetting('require_email_verification', '0') === '1';
    $emailVerified       = $requireVerification ? 0 : 1;

    $stmt = $db->prepare(
        'INSERT INTO users
         (first_name, last_name, email, phone, password, state, country, department, graduation_year, terms_accepted, email_verified)
         VALUES (:fn, :ln, :em, :ph, :pw, :st, :co, :dp, :gy, :terms, :ev)'
    );
    $stmt->execute([
        ':fn'    => trim($data['first_name']),
        ':ln'    => trim($data['last_name']),
        ':em'    => trim($data['email']),
        ':ph'    => trim($data['phone'] ?? ''),
        ':pw'    => $hash,
        ':st'    => trim($data['state'] ?? ''),
        ':co'    => trim($data['country'] ?? 'Nigeria'),
        ':dp'    => trim($data['department'] ?? ''),
        ':gy'    => !empty($data['graduation_year']) ? (int)$data['graduation_year'] : null,
        ':terms' => !empty($data['terms_accepted']) ? 1 : 0,
        ':ev'    => $emailVerified,
    ]);

    $newId = (int)$db->lastInsertId();

    // If verification required, create a token
    $verificationToken = null;
    if ($requireVerification) {
        $verificationToken = bin2hex(random_bytes(32));
        $db->prepare(
            'INSERT INTO email_verifications (user_id, token, expires_at)
             VALUES (:uid, :tok, DATE_ADD(NOW(), INTERVAL 24 HOUR))
             ON DUPLICATE KEY UPDATE token = :tok2, expires_at = DATE_ADD(NOW(), INTERVAL 24 HOUR)'
        )->execute([':uid' => $newId, ':tok' => $verificationToken, ':tok2' => $verificationToken]);
    }

    return ['ok' => true, 'user_id' => $newId, 'verification_token' => $verificationToken];
}

/**
 * Create a phone-only account from an admin bulk upload.
 * Default password '12345678'; account is flagged must_change_password so the
 * member is forced to set a real email + new password on first login.
 */
function bulkCreateUser(PDO $db, string $firstName, string $lastName, string $phone): int
{
    $hash = password_hash('12345678', PASSWORD_BCRYPT, ['cost' => 12]);

    $stmt = $db->prepare(
        'INSERT INTO users
         (first_name, last_name, phone, password, role, is_active, email_verified, must_change_password, country)
         VALUES (:fn, :ln, :ph, :pw, "member", 1, 1, 1, "Nigeria")'
    );
    $stmt->execute([
        ':fn' => $firstName,
        ':ln' => $lastName,
        ':ph' => $phone,
        ':pw' => $hash,
    ]);

    return (int)$db->lastInsertId();
}
