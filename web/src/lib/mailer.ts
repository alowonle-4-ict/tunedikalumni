import "server-only";
import nodemailer from "nodemailer";
import { appUrl, getSecret, getSetting } from "./settings";

type Recipient = { email: string | null; first_name?: string; firstName?: string; lastName?: string; last_name?: string };

function esc(s: string): string {
  return s.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);
}

async function wrapper(title: string, body: string): Promise<string> {
  const siteName = esc(await getSetting("site_name", "TUNEDIK Alumni"));
  return `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${esc(title)}</title></head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:30px 10px;">
<table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.1);">
<tr><td style="background:#0d3b6e;padding:24px 30px;"><h1 style="margin:0;color:#fff;font-size:22px;">${siteName}</h1></td></tr>
<tr><td style="padding:30px;">${body}</td></tr>
<tr><td style="background:#f4f6f8;padding:16px 30px;text-align:center;color:#999;font-size:12px;">&copy; ${siteName} — All rights reserved</td></tr>
</table></td></tr></table></body></html>`;
}

/** SMTP transport for the configured account, or null when SMTP isn't set up. `pool` reuses one connection for bulk sends. */
export async function createTransport(pool = false) {
  const user = await getSecret("smtp_username");
  if (!user) return null;
  const ssl = (await getSecret("smtp_encryption", "tls")).toLowerCase() === "ssl";
  return nodemailer.createTransport({
    host: await getSecret("smtp_host", "smtp.gmail.com"),
    port: Number(await getSecret("smtp_port", "587")),
    secure: ssl,
    requireTLS: !ssl,
    auth: { user, pass: await getSecret("smtp_password") },
    ...(pool ? { pool: true, maxConnections: 3, maxMessages: 500 } : {}),
  });
}

export function smtpConfigured(): Promise<boolean> {
  return getSecret("smtp_username").then(Boolean);
}

/** Sends one email over the same SMTP account the PHP site uses. Never throws: returns false and logs. */
export async function sendMail(
  to: Recipient,
  subject: string,
  title: string,
  bodyHtml: string,
  text: string,
  shared?: Awaited<ReturnType<typeof createTransport>>,
): Promise<boolean> {
  if (!to.email) return false;
  try {
    const transport = shared ?? (await createTransport());
    if (!transport) {
      console.warn(`[mail] SMTP not configured; skipped "${subject}"`);
      return false;
    }
    const first = to.first_name ?? to.firstName ?? "";
    const last = to.last_name ?? to.lastName ?? "";
    await transport.sendMail({
      from: { name: await getSecret("smtp_from_name", "TUNEDIK Alumni"), address: await getSecret("smtp_from_email", "noreply@tunedik.org") },
      to: { name: `${first} ${last}`.trim(), address: to.email },
      subject,
      html: await wrapper(title, bodyHtml),
      text,
    });
    return true;
  } catch (e) {
    console.error(`[mail] "${subject}" failed:`, e instanceof Error ? e.message : e);
    return false;
  }
}

const button = (href: string, label: string) =>
  `<p style="text-align:center;margin:28px 0;"><a href="${href}" style="background:#0d3b6e;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">${label}</a></p>`;

function naira(n: number): string {
  return "₦" + n.toLocaleString("en-NG", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export async function sendWelcomeEmail(user: { email: string | null; firstName: string; lastName: string }) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const fee = naira(Number(await getSetting("registration_fee", "5000")));
  const first = esc(user.firstName);
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${first}</strong>,</p>
<p style="color:#555;">Welcome to <strong>${esc(site)}</strong>! Your account has been created successfully.</p>
<p style="color:#555;">To get started, please log in and pay the one-time registration fee of <strong>${fee}</strong>. Afterward, you'll choose how often to pay your membership dues (Monthly, Quarterly, Biannually, or Annually).</p>
<p style="color:#555;">You can pay online via Paystack or upload an offline bank transfer receipt.</p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, `Welcome to ${site}`, `Welcome to ${site}`, body, `Dear ${user.firstName}, welcome to ${site}. Please log in to complete your membership payment.`);
}

export async function sendVerificationEmail(user: { email: string | null; firstName: string; lastName: string }, token: string) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const link = `${appUrl()}/verify-email?token=${encodeURIComponent(token)}`;
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">Thank you for registering with <strong>${esc(site)}</strong>. Please verify your email address to activate your account.</p>
${button(link, "Verify Email Address")}
<p style="color:#999;font-size:12px;">This link expires in <strong>24 hours</strong>. If you didn't register, you can safely ignore this email.</p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, `Verify Your Email — ${site}`, "Verify Your Email Address", body, `Dear ${user.firstName}, please verify your email by visiting: ${link} (expires in 24 hours)`);
}

export async function sendPaymentConfirmationEmail(
  user: { email: string | null; firstName: string; lastName: string },
  membership: { membershipId: string; membershipExpiryDate: string | null },
  amount: number,
) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const memId = esc(membership.membershipId);
  const expiry = membership.membershipExpiryDate
    ? new Date(`${membership.membershipExpiryDate}T12:00:00Z`).toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" })
    : "—";
  const amt = naira(amount);
  const row = (label: string, value: string, shaded: boolean) =>
    `<tr${shaded ? ' style="background:#f4f6f8;"' : ""}><td style="padding:10px 14px;font-weight:bold;color:#333;width:40%;">${label}</td><td style="padding:10px 14px;color:#555;">${value}</td></tr>`;
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">Your payment of <strong>${amt}</strong> has been received and your membership is now <strong style="color:#198754;">ACTIVE</strong>.</p>
<table style="width:100%;border-collapse:collapse;margin:20px 0;">
${row("Membership ID", `<strong style="color:#0d3b6e;">${memId}</strong>`, true)}${row("Expiry Date", expiry, false)}${row("Amount Paid", amt, true)}
</table>
<p style="color:#555;">Keep this email as proof of your membership.</p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, `Membership Activated — ${membership.membershipId}`, "Membership Activated", body, `Dear ${user.firstName}, your membership ${membership.membershipId} is now active. Expires: ${expiry}.`);
}

type Person = { email: string | null; firstName: string; lastName: string };
const fmtExpiry = (d: string | null) =>
  d ? new Date(`${d}T12:00:00Z`).toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" }) : "—";

export async function sendPaymentApprovedEmail(user: Person, membership: { membershipId: string; membershipExpiryDate: string | null }) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const memId = esc(membership.membershipId);
  const expiry = fmtExpiry(membership.membershipExpiryDate);
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">Your offline payment has been <strong style="color:#198754;">approved</strong> and your membership is now <strong style="color:#198754;">ACTIVE</strong>.</p>
<table style="width:100%;border-collapse:collapse;margin:20px 0;">
<tr style="background:#f4f6f8;"><td style="padding:10px 14px;font-weight:bold;color:#333;width:40%;">Membership ID</td><td style="padding:10px 14px;color:#0d3b6e;font-weight:bold;">${memId}</td></tr>
<tr><td style="padding:10px 14px;font-weight:bold;color:#333;">Expiry Date</td><td style="padding:10px 14px;color:#555;">${expiry}</td></tr>
</table>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, `Payment Approved — Membership Active (${membership.membershipId})`, "Payment Approved", body, `Dear ${user.firstName}, your payment is approved. Membership ${membership.membershipId} active until ${expiry}.`);
}

export async function sendPaymentRejectedEmail(user: Person, reason: string) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">Unfortunately, your payment receipt could not be verified and has been <strong style="color:#dc3545;">rejected</strong>.</p>
${reason ? `<p style="color:#555;"><strong>Reason:</strong> ${esc(reason)}</p>` : ""}
<p style="color:#555;">Please log in to your dashboard and re-submit a valid receipt, or contact support for assistance.</p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, "Payment Receipt Rejected — Action Required", "Payment Rejected", body, `Dear ${user.firstName}, your payment receipt was rejected. Please re-submit or contact support.`);
}

/** Admin bulk email: personalises {first_name}/{last_name}/{email} and reuses one pooled SMTP connection. */
export async function sendBulkEmail(recipients: Person[], subject: string, body: string): Promise<{ sent: number; failed: number; configured: boolean }> {
  const transport = await createTransport(true);
  if (!transport) return { sent: 0, failed: recipients.length, configured: false };
  const site = esc(await getSetting("site_name", "TUNEDIK Alumni"));
  let sent = 0;
  let failed = 0;
  const queue = [...recipients];
  const worker = async () => {
    for (let r = queue.shift(); r; r = queue.shift()) {
      const personal = body.replaceAll("{first_name}", r.firstName).replaceAll("{last_name}", r.lastName).replaceAll("{email}", r.email ?? "");
      const html = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(r.firstName)}</strong>,</p>
<div style="color:#555;line-height:1.7">${esc(personal).replace(/\n/g, "<br>")}</div>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${site} Team</strong></p>`;
      if (await sendMail(r, subject, subject, html, personal, transport)) sent++;
      else failed++;
    }
  };
  await Promise.all([worker(), worker(), worker()]);
  transport.close();
  return { sent, failed, configured: true };
}

export async function sendReceiptSubmittedEmail(user: { email: string | null; firstName: string; lastName: string }) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">Thank you for submitting your payment receipt. It has been received and is awaiting verification by our financial team.</p>
<p style="color:#555;">You will receive another email once your payment has been approved and your membership activated.</p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, "Payment Receipt Received — Pending Verification", "Receipt Received — Pending Verification", body, `Dear ${user.firstName}, your payment receipt has been received and is pending verification.`);
}

export async function sendPasswordResetEmail(user: { email: string | null; firstName: string; lastName: string }, token: string) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const link = `${appUrl()}/reset-password?token=${encodeURIComponent(token)}`;
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">We received a request to reset your password. Click the button below to set a new one. This link expires in <strong>1 hour</strong>.</p>
${button(link, "Reset Password")}
<p style="color:#999;font-size:12px;">If you didn't request this, you can safely ignore this email. Your password will not change.</p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, `Reset Your Password — ${site}`, "Reset Your Password", body, `Dear ${user.firstName}, visit this link to reset your password (expires in 1 hour): ${link}`);
}

/** NEC results: tells the winner (includes/election_functions.php sendElectionWinnerEmail). */
export async function sendElectionWinnerEmail(user: { email: string | null; firstName: string; lastName: string }, positionTitle: string) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(`${user.firstName} ${user.lastName}`)}</strong>,</p>
<p style="color:#555;">We are delighted to inform you that you have been <strong>elected</strong> as <strong>${esc(positionTitle)}</strong> of the ${esc(site)}.</p>
<p style="color:#555;">Your fellow members have placed their trust in you. We congratulate you on this achievement and look forward to your leadership and contributions.</p>
<p style="margin-top:24px;color:#555;">Warm regards,<br><strong>${esc(site)} NEC</strong></p>`;
  return sendMail(user, `🏆 Congratulations! You've won the election — ${positionTitle}`, "Congratulations!", body, `Dear ${user.firstName}, you have been elected as ${positionTitle} of the ${site}.`);
}

/** Daily reminder before a membership expires (includes/mailer.php sendExpiryWarningEmail). */
export async function sendExpiryWarningEmail(
  user: { email: string | null; firstName: string; lastName: string },
  expiryDate: string,
  daysLeft: number,
  shared?: Awaited<ReturnType<typeof createTransport>>,
) {
  const site = await getSetting("site_name", "TUNEDIK Alumni");
  const exp = fmtExpiry(expiryDate);
  const link = `${appUrl()}/payment`;
  const body = `<p style="color:#333;font-size:16px;">Dear <strong>${esc(user.firstName)}</strong>,</p>
<p style="color:#555;">Your alumni membership expires in <strong>${daysLeft} day(s)</strong> on <strong>${exp}</strong>.</p>
<p style="color:#555;">Renew now to keep your membership active and retain access to all member benefits.</p>
<p style="text-align:center;margin:28px 0;"><a href="${link}" style="background:#e67e22;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">Renew Membership</a></p>
<p style="margin-top:24px;color:#555;">Best regards,<br><strong>${esc(site)} Team</strong></p>`;
  return sendMail(user, `Membership Expiring in ${daysLeft} Day(s) — Action Required`, "Your Membership Expires Soon", body, `Dear ${user.firstName}, your membership expires in ${daysLeft} day(s) on ${exp}. Please renew: ${link}`, shared);
}
