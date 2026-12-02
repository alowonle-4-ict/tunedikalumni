<?php
/**
 * TUNEDIK — One-time Demo Account Creator
 *
 * Creates (or reports on) a fully-registered, ACTIVE demo member account —
 * same end-state as a real member who registered, paid their registration
 * fee, and paid a year of dues. Safe to re-run: if the demo email already
 * exists, it just prints the existing account's status instead of touching it.
 *
 * Run once via browser/curl, protected by your existing cron key
 * (Admin → Settings → General → Cron Key):
 *   https://yourdomain.com/create_demo_account.php?key=YOUR_CRON_KEY
 *
 * Optional overrides (all optional):
 *   &email=demo@example.com&password=SomePass123&first_name=Jane&last_name=Doe
 *
 * DELETE THIS FILE after use — an account-creation endpoint should not be
 * left reachable on a live site.
 */

require_once __DIR__ . '/config/app.php';

$configuredKey = getSetting('cron_key', '');
$suppliedKey   = $_GET['key'] ?? '';

if (empty($configuredKey) || !hash_equals($configuredKey, $suppliedKey)) {
    http_response_code(403);
    exit('Forbidden. Set Admin -> Settings -> General -> Cron Key, then pass it as ?key=...');
}

header('Content-Type: text/plain');

$email     = trim($_GET['email']     ?? 'demo.member@tunedik.ng');
$password  = trim($_GET['password']  ?? 'TunedikDemo@2026');
$firstName = trim($_GET['first_name'] ?? 'Demo');
$lastName  = trim($_GET['last_name']  ?? 'Member');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Invalid email: {$email}\n");
}
if (strlen($password) < 8) {
    exit("Password must be at least 8 characters.\n");
}

$db = getDB();

// ── Already exists? Just report current state, don't touch it ──────────────
$existing = $db->prepare('SELECT id FROM users WHERE email = :em LIMIT 1');
$existing->execute([':em' => $email]);
$existingUser = $existing->fetch();

if ($existingUser) {
    $userId = (int)$existingUser['id'];
    $membership = getUserMembership($userId);
    echo "Demo account already exists (user_id {$userId}).\n";
    echo "Email:    {$email}\n";
    echo "Status:   " . ($membership['status'] ?? 'no membership record') . "\n";
    if ($membership) {
        echo "ID:       {$membership['membership_id']}\n";
        echo "Expires:  {$membership['membership_expiry_date']}\n";
    }
    exit;
}

// ── Create the user (same path as public registration) ─────────────────────
$result = registerUser([
    'first_name'      => $firstName,
    'last_name'       => $lastName,
    'email'           => $email,
    'phone'           => '+2348000000000',
    'password'        => $password,
    'state'           => 'Ekiti',
    'country'         => 'Nigeria',
    'department'      => 'Computer Science',
    'graduation_year' => (string)(date('Y') - 5),
    'terms_accepted'  => 1,
]);

if (!$result['ok']) {
    exit('Registration failed: ' . $result['error'] . "\n");
}

$userId = (int)$result['user_id'];

// Skip email verification / 2FA friction for this demo login
$db->prepare('UPDATE users SET email_verified = 1, is_active = 1, matric_number = :mn WHERE id = :id')
   ->execute([':mn' => 'DEMO/2020/001', ':id' => $userId]);

// ── Registration fee payment (activates membership) ─────────────────────────
$regRef = 'DEMO-REG-' . strtoupper(bin2hex(random_bytes(4)));
$db->prepare(
    'INSERT INTO payments (user_id, amount, method, payment_type, status, reference, notes, approved_by, approved_at)
     VALUES (:uid, :amt, "manual", "registration", "success", :ref, "Demo account seed script", :uid, NOW())'
)->execute([
    ':uid' => $userId,
    ':amt' => (float)getSetting('registration_fee', '5000'),
    ':ref' => $regRef,
]);
finalizePaymentSuccess(['user_id' => $userId, 'payment_type' => 'registration']);

// ── One year of dues (extends expiry to +12 months) ──────────────────────────
$duesRef = 'DEMO-DUES-' . strtoupper(bin2hex(random_bytes(4)));
$db->prepare(
    'INSERT INTO payments (user_id, amount, method, payment_type, dues_period, status, reference, notes, approved_by, approved_at)
     VALUES (:uid, :amt, "manual", "dues", "annually", "success", :ref, "Demo account seed script", :uid, NOW())'
)->execute([
    ':uid' => $userId,
    ':amt' => duesAmountForPeriod('annually'),
    ':ref' => $duesRef,
]);
finalizePaymentSuccess(['user_id' => $userId, 'payment_type' => 'dues', 'dues_period' => 'annually']);

$membership = getUserMembership($userId);

echo "Demo member account created.\n\n";
echo "Login URL: " . BASE_URL . "/pages/login.php\n";
echo "Email:     {$email}\n";
echo "Password:  {$password}\n";
echo "Membership ID: {$membership['membership_id']}\n";
echo "Status:        {$membership['status']}\n";
echo "Expires:       {$membership['membership_expiry_date']}\n\n";
echo "Delete this file (create_demo_account.php) now that the account exists.\n";
