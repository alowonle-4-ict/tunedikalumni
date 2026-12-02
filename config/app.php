<?php
/**
 * TUNEDIK — Application Bootstrap
 * Include this file at the top of every page.
 */

// ── Output buffering — allows header()/redirect() to work even after output ──
if (ob_get_level() === 0) {
    ob_start();
}

// ── Error reporting (set to 0 in production) ──────────────────────────────
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// ── HTTPS enforcement (disable for local dev) ────────────────────────────
if (!defined('DISABLE_HTTPS') && !empty($_SERVER['HTTP_HOST'])) {
    $isLocal = in_array($_SERVER['HTTP_HOST'], ['localhost', '127.0.0.1'], true)
            || str_starts_with($_SERVER['HTTP_HOST'], 'localhost:');
    if (!$isLocal && empty($_SERVER['HTTPS'])) {
        $redirect = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        header('Location: ' . $redirect, true, 301);
        exit;
    }
}

// ── Absolute base path ────────────────────────────────────────────────────
define('ROOT_PATH', dirname(__DIR__));

// ── Site base URL — set this to your domain root (no trailing slash) ──────
// For local dev (php -S localhost:8080 router.php): auto-detects as http://localhost:8080
// For cPanel subfolder (e.g. /alumni/): also auto-detects correctly.
// Override only if auto-detection is wrong:
//   define('BASE_URL', 'http://localhost:8080');
if (!defined('BASE_URL')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';

    // Remove known sub-paths: /pages/, /admin/, /financial/, /nec/, /api/
    $base = preg_replace('#/(pages|admin|financial|nec|api)(/[^/]*)?$#', '', $script);
    // Remove any trailing filename (e.g. /index.php → '')
    $base = preg_replace('#/[^/]+\.php$#', '', $base);

    define('BASE_URL', rtrim($scheme . '://' . $host . $base, '/'));
}

// ── Session ───────────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    session_start();
}

// ── Autoload core files ───────────────────────────────────────────────────
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/includes/functions.php';
require_once ROOT_PATH . '/includes/auth.php';

// Auto-cleanup disabled — stale pending account cleanup is manual only.
// Admin can trigger it from Reports page.
