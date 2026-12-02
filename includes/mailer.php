<?php
/**
 * TUNEDIK — Email Notification System (PHPMailer)
 *
 * Requires PHPMailer in /vendor/phpmailer/
 * Download: https://github.com/PHPMailer/PHPMailer/releases
 * Place Exception.php, PHPMailer.php, SMTP.php in /vendor/phpmailer/
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Only load if PHPMailer is present
$phpmailerPath = ROOT_PATH . '/vendor/phpmailer/PHPMailer.php';
if (file_exists($phpmailerPath)) {
    require_once ROOT_PATH . '/vendor/phpmailer/Exception.php';
    require_once ROOT_PATH . '/vendor/phpmailer/PHPMailer.php';
    require_once ROOT_PATH . '/vendor/phpmailer/SMTP.php';
    define('PHPMAILER_AVAILABLE', true);
} else {
    define('PHPMAILER_AVAILABLE', false);
}

// ─────────────────────────────────────────────────────────────
// Internal: build a configured PHPMailer instance
// ─────────────────────────────────────────────────────────────
function buildMailer(): ?PHPMailer
{
    if (!PHPMAILER_AVAILABLE) {
        error_log('PHPMailer not found. Email not sent.');
        return null;
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = getSetting('smtp_host', 'smtp.gmail.com');
    $mail->Port       = (int)getSetting('smtp_port', '587');
    $mail->SMTPAuth   = true;
    $mail->Username   = getSetting('smtp_username');
    $mail->Password   = getSetting('smtp_password');
    $mail->SMTPSecure = strtolower(getSetting('smtp_encryption', 'tls')) === 'ssl'
                        ? PHPMailer::ENCRYPTION_SMTPS
                        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet    = 'UTF-8';

    $fromEmail = getSetting('smtp_from_email', 'noreply@tunedik.org');
    $fromName  = getSetting('smtp_from_name',  'TUNEDIK Alumni');
    $mail->setFrom($fromEmail, $fromName);

    return $mail;
}

// ─────────────────────────────────────────────────────────────
// Internal: HTML email wrapper
// ─────────────────────────────────────────────────────────────
function emailWrapper(string $title, string $body): string
{
    $siteName = getSetting('site_name', 'TUNEDIK Alumni');
    return <<<HTML
    <!DOCTYPE html>
    <html>
    <head><meta charset="UTF-8"><title>{$title}</title></head>
    <body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,sans-serif;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td align="center" style="padding:30px 10px;">
            <table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.1);">
              <tr>
                <td style="background:#0d3b6e;padding:24px 30px;">
                  <h1 style="margin:0;color:#fff;font-size:22px;">{$siteName}</h1>
                </td>
              </tr>
              <tr>
                <td style="padding:30px;">
                  {$body}
                </td>
              </tr>
              <tr>
                <td style="background:#f4f6f8;padding:16px 30px;text-align:center;color:#999;font-size:12px;">
                  &copy; {$siteName} — All rights reserved
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    </body>
    </html>
    HTML;
}

// ─────────────────────────────────────────────────────────────
// 1. Welcome Email
// ─────────────────────────────────────────────────────────────
function sendWelcomeEmail(array $user): bool
{
    $mail = buildMailer();
    if (!$mail) return false;

    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');
        $fee       = formatCurrency((float)getSetting('registration_fee', '5000'));

        $body = emailWrapper('Welcome to ' . $siteName, <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Welcome to <strong>{$siteName}</strong>! Your account has been created successfully.</p>
        <p style="color:#555;">To get started, please log in and pay the one-time registration fee of <strong>{$fee}</strong>. Afterward, you'll choose how often to pay your membership dues (Monthly, Quarterly, Biannually, or Annually).</p>
        <p style="color:#555;">You can pay online via Paystack or upload an offline bank transfer receipt.</p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);

        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Welcome to ' . $siteName;
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, welcome to {$siteName}. Please log in to complete your membership payment.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Welcome email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// 2. Payment Confirmation (Paystack online)
// ─────────────────────────────────────────────────────────────
function sendPaymentConfirmationEmail(array $user, array $membership, float $amount): bool
{
    $mail = buildMailer();
    if (!$mail) return false;

    try {
        $firstName  = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName   = getSetting('site_name', 'TUNEDIK Alumni');
        $memId      = htmlspecialchars($membership['membership_id'], ENT_QUOTES);
        $expiry     = formatDate($membership['membership_expiry_date']);
        $amountFmt  = formatCurrency($amount);

        $body = emailWrapper('Membership Activated', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Your payment of <strong>{$amountFmt}</strong> has been received and your membership is now <strong style="color:#198754;">ACTIVE</strong>.</p>
        <table style="width:100%;border-collapse:collapse;margin:20px 0;">
          <tr style="background:#f4f6f8;">
            <td style="padding:10px 14px;font-weight:bold;color:#333;width:40%;">Membership ID</td>
            <td style="padding:10px 14px;color:#0d3b6e;font-weight:bold;">{$memId}</td>
          </tr>
          <tr>
            <td style="padding:10px 14px;font-weight:bold;color:#333;">Expiry Date</td>
            <td style="padding:10px 14px;color:#555;">{$expiry}</td>
          </tr>
          <tr style="background:#f4f6f8;">
            <td style="padding:10px 14px;font-weight:bold;color:#333;">Amount Paid</td>
            <td style="padding:10px 14px;color:#555;">{$amountFmt}</td>
          </tr>
        </table>
        <p style="color:#555;">Keep this email as proof of your membership.</p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);

        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Membership Activated — ' . $memId;
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, your membership {$memId} is now active. Expires: {$expiry}.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Payment confirmation email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// 3. Offline Receipt Submitted
// ─────────────────────────────────────────────────────────────
function sendReceiptSubmittedEmail(array $user): bool
{
    $mail = buildMailer();
    if (!$mail) return false;

    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');

        $body = emailWrapper('Receipt Received — Pending Verification', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Thank you for submitting your payment receipt. It has been received and is awaiting verification by our financial team.</p>
        <p style="color:#555;">You will receive another email once your payment has been approved and your membership activated.</p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);

        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Payment Receipt Received — Pending Verification';
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, your payment receipt has been received and is pending verification.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Receipt submitted email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// 4. Offline Payment Approved
// ─────────────────────────────────────────────────────────────
function sendPaymentApprovedEmail(array $user, array $membership): bool
{
    $mail = buildMailer();
    if (!$mail) return false;

    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');
        $memId     = htmlspecialchars($membership['membership_id'], ENT_QUOTES);
        $expiry    = formatDate($membership['membership_expiry_date']);

        $body = emailWrapper('Payment Approved — Membership Active', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Your offline payment has been <strong style="color:#198754;">approved</strong> and your membership is now <strong style="color:#198754;">ACTIVE</strong>.</p>
        <table style="width:100%;border-collapse:collapse;margin:20px 0;">
          <tr style="background:#f4f6f8;">
            <td style="padding:10px 14px;font-weight:bold;color:#333;width:40%;">Membership ID</td>
            <td style="padding:10px 14px;color:#0d3b6e;font-weight:bold;">{$memId}</td>
          </tr>
          <tr>
            <td style="padding:10px 14px;font-weight:bold;color:#333;">Expiry Date</td>
            <td style="padding:10px 14px;color:#555;">{$expiry}</td>
          </tr>
        </table>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);

        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Payment Approved — Membership Active (' . $memId . ')';
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, your payment is approved. Membership {$memId} active until {$expiry}.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Approval email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// Password Reset
// ─────────────────────────────────────────────────────────────
function sendPasswordResetEmail(array $user, string $token): bool
{
    $mail = buildMailer();
    if (!$mail) return false;
    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');
        $link      = BASE_URL . '/pages/reset_password.php?token=' . urlencode($token);
        $body = emailWrapper('Reset Your Password', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">We received a request to reset your password. Click the button below to set a new one. This link expires in <strong>1 hour</strong>.</p>
        <p style="text-align:center;margin:28px 0;">
          <a href="{$link}" style="background:#0d3b6e;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">Reset Password</a>
        </p>
        <p style="color:#999;font-size:12px;">If you didn't request this, you can safely ignore this email. Your password will not change.</p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);
        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Reset Your Password — ' . $siteName;
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, visit this link to reset your password (expires in 1 hour): {$link}";
        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log('Password reset email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// Committee Assignment
// ─────────────────────────────────────────────────────────────
function sendCommitteeAssignmentEmail(array $user, string $committeeName, string $role): bool
{
    $mail = buildMailer();
    if (!$mail) return false;
    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');
        $roleLabel = $role === 'chair' ? 'Chair' : 'Member';
        $link      = BASE_URL . '/pages/committees.php';
        $body = emailWrapper('You Have Been Added to a Committee', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">You have been assigned as <strong>{$roleLabel}</strong> of the <strong>{$committeeName}</strong> committee.</p>
        <p style="text-align:center;margin:28px 0;">
          <a href="{$link}" style="background:#0d3b6e;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">View Committee</a>
        </p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);
        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Committee Assignment — ' . $committeeName;
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, you have been assigned as {$roleLabel} of the {$committeeName} committee.";
        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log('Committee assignment email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// Membership Expiry Warning
// ─────────────────────────────────────────────────────────────
function sendExpiryWarningEmail(array $user, string $expiryDate, int $daysLeft): bool
{
    $mail = buildMailer();
    if (!$mail) return false;
    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');
        $expFmt    = date('d M Y', strtotime($expiryDate));
        $link      = BASE_URL . '/pages/payment.php';
        $body = emailWrapper('Your Membership Expires Soon', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Your alumni membership expires in <strong>{$daysLeft} day(s)</strong> on <strong>{$expFmt}</strong>.</p>
        <p style="color:#555;">Renew now to keep your membership active and retain access to all member benefits.</p>
        <p style="text-align:center;margin:28px 0;">
          <a href="{$link}" style="background:#e67e22;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">Renew Membership</a>
        </p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);
        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Membership Expiring in ' . $daysLeft . ' Day(s) — Action Required';
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, your membership expires in {$daysLeft} day(s) on {$expFmt}. Please renew: {$link}";
        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log('Expiry warning email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// Email Verification
// ─────────────────────────────────────────────────────────────
function sendVerificationEmail(array $user, string $token): bool
{
    $mail = buildMailer();
    if (!$mail) return false;
    try {
        $firstName = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName  = getSetting('site_name', 'TUNEDIK Alumni');
        $link      = BASE_URL . '/pages/verify_email.php?token=' . urlencode($token);
        $body = emailWrapper('Verify Your Email Address', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Thank you for registering with <strong>{$siteName}</strong>. Please verify your email address to activate your account.</p>
        <p style="text-align:center;margin:28px 0;">
          <a href="{$link}" style="background:#0d3b6e;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">Verify Email Address</a>
        </p>
        <p style="color:#999;font-size:12px;">This link expires in <strong>24 hours</strong>. If you didn't register, you can safely ignore this email.</p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);
        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Verify Your Email — ' . $siteName;
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, please verify your email by visiting: {$link} (expires in 24 hours)";
        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log('Verification email failed: ' . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────
// 5. Offline Payment Rejected
// ─────────────────────────────────────────────────────────────
function sendPaymentRejectedEmail(array $user, string $reason = ''): bool
{
    $mail = buildMailer();
    if (!$mail) return false;

    try {
        $firstName  = htmlspecialchars($user['first_name'], ENT_QUOTES);
        $siteName   = getSetting('site_name', 'TUNEDIK Alumni');
        $reasonText = $reason
            ? '<p style="color:#555;"><strong>Reason:</strong> ' . htmlspecialchars($reason, ENT_QUOTES) . '</p>'
            : '';

        $body = emailWrapper('Payment Receipt Rejected', <<<HTML
        <p style="color:#333;font-size:16px;">Dear <strong>{$firstName}</strong>,</p>
        <p style="color:#555;">Unfortunately, your payment receipt could not be verified and has been <strong style="color:#dc3545;">rejected</strong>.</p>
        {$reasonText}
        <p style="color:#555;">Please log in to your dashboard and re-submit a valid receipt, or contact support for assistance.</p>
        <p style="margin-top:24px;color:#555;">Best regards,<br><strong>{$siteName} Team</strong></p>
        HTML);

        $mail->addAddress($user['email'], $user['first_name'] . ' ' . $user['last_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Payment Receipt Rejected — Action Required';
        $mail->Body    = $body;
        $mail->AltBody = "Dear {$firstName}, your payment receipt was rejected. Please re-submit or contact support.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Rejection email failed: ' . $e->getMessage());
        return false;
    }
}
