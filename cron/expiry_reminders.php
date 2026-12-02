<?php
/**
 * TUNEDIK — Expiry Reminder Cron
 *
 * Run daily via cPanel cron job:
 *   curl -s "https://yourdomain.com/cron/expiry_reminders.php?key=YOUR_CRON_KEY" > /dev/null
 *
 * Set CRON_KEY in Admin → Settings → General (setting key: cron_key).
 * If no key is set, access is blocked.
 */

require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/mailer.php';

// Must supply the correct cron key
$configuredKey = getSetting('cron_key', '');
$suppliedKey   = $_GET['key'] ?? '';

if (empty($configuredKey) || !hash_equals($configuredKey, $suppliedKey)) {
    http_response_code(403);
    exit('Forbidden');
}

$result = sendExpiryReminders();

if ($result['skipped']) {
    echo 'Skipped (already ran today)';
} else {
    echo 'Sent ' . $result['sent'] . ' reminder(s)';
}
