"use server";

import { redirect } from "next/navigation";
import { and, eq, gte, inArray, isNull, lte, ne, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import type { Role } from "@/db/schema";
import { hashPassword, requireRole } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { auditLog } from "@/lib/security";
import { updateSetting, getSetting } from "@/lib/settings";
import { deleteUpload, IMAGE_TYPES, saveUpload, MAX_UPLOAD_BYTES } from "@/lib/storage";
import { sendBulkEmail } from "@/lib/mailer";
import { todayLagos } from "@/lib/format";
import {
  backfillRegistrationActivations,
  broadcastNotification,
  bulkMarkPaid,
  cleanupStalePendingUsers,
  deleteBlocker,
  deleteUserCompletely,
  manualClearance,
  reviewPayment,
} from "@/lib/staff";

export type PanelState = { errors?: string[]; ok?: string };
const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;
/** Only redirect back into the panel the form came from (never to an outside URL). */
const back = (fd: FormData, fallback: string) => {
  const b = str(fd, "back");
  return /^\/(admin|financial)(\/|$|\?)/.test(b) ? b : fallback;
};

// ── Payments (admin + financial) ─────────────────────────────────
export async function reviewPaymentAction(fd: FormData): Promise<void> {
  const staff = await requireRole("admin", "financial_secretary");
  const approve = str(fd, "decision") === "approve";
  // The finance panel may only act on pending bank-transfer receipts, as in PHP.
  const r = await reviewPayment(num(fd, "payment_id"), approve, str(fd, "notes"), staff, staff.role !== "admin" || str(fd, "scope") === "offline");
  if (!r) await setFlash("danger", "Payment not found or no longer pending.");
  else if (!r.ok) await setFlash("warning", r.message);
  else if (r.approved) {
    await auditLog("payment_approved", `Approved payment #${num(fd, "payment_id")} for ${r.name}`, staff.id);
    await setFlash("success", `${r.name}'s payment has been approved. Membership ID ${r.membershipId} is now active.${r.emailed ? " A confirmation email has been sent." : ""}`);
  } else {
    await auditLog("payment_rejected", `Rejected payment #${num(fd, "payment_id")} for ${r.name}`, staff.id);
    await setFlash("warning", `${r.name}'s payment has been rejected.${str(fd, "notes") ? ` Reason: ${str(fd, "notes")}.` : ""}${r.emailed ? " Member has been notified by email." : ""}`);
  }
  redirect(back(fd, "/admin/payments"));
}

export async function manualClearanceAction(fd: FormData): Promise<void> {
  const staff = await requireRole("admin", "financial_secretary");
  const r = await manualClearance({
    userId: num(fd, "user_id"),
    paymentType: str(fd, "payment_type"),
    duesPeriod: str(fd, "dues_period"),
    amount: Number(str(fd, "amount")),
    method: str(fd, "pay_method"),
    reference: str(fd, "reference"),
    notes: str(fd, "notes"),
    approver: staff,
  });
  const base = staff.role === "admin" && back(fd, "").startsWith("/admin") ? "/admin/clear-payment" : "/financial/clear-payment";
  if (!r) {
    await setFlash("danger", "Invalid submission. Please try again.");
  } else {
    await auditLog("manual_clearance", `Manually cleared payment for ${r.name}`, staff.id);
    await setFlash("success", `${r.name} has been manually cleared. Membership ID ${r.membershipId} is now active.${r.emailed ? " A confirmation email has been sent to the member." : ""}`);
  }
  redirect(base);
}

// ── Users (admin) ────────────────────────────────────────────────
const ROLES: Role[] = ["member", "financial_secretary", "admin", "nec_member"];

export async function userAction(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const uid = num(fd, "user_id");
  const action = str(fd, "action");
  const db = await getDb();
  const to = back(fd, "/admin/users");
  if (!uid || uid === admin.id) {
    await setFlash("danger", "You can't change your own account here.");
    redirect(to);
  }
  const U = schema.users;
  switch (action) {
    case "set_role": {
      const role = str(fd, "role") as Role;
      if (ROLES.includes(role)) {
        await db.update(U).set({ role }).where(eq(U.id, uid));
        await auditLog("role_changed", `Set user #${uid} role to ${role}`, admin.id);
        await setFlash("success", "Role updated successfully.");
      }
      break;
    }
    case "suspend": {
      const reason = str(fd, "suspension_reason");
      if (!reason) await setFlash("danger", "A suspension reason is required.");
      else {
        await db.update(U).set({ isActive: false, suspensionReason: reason, suspendedAt: new Date(), suspendedBy: admin.id }).where(eq(U.id, uid));
        await auditLog("user_suspended", `Suspended user #${uid}: ${reason}`, admin.id);
        await setFlash("warning", "User suspended successfully.");
      }
      break;
    }
    case "unsuspend":
      await db.update(U).set({ isActive: true, suspensionReason: null, suspendedAt: null, suspendedBy: null }).where(eq(U.id, uid));
      await setFlash("success", "User unsuspended successfully.");
      break;
    case "toggle_active":
      await db.update(U).set({ isActive: sql`NOT ${U.isActive}`, suspensionReason: null, suspendedAt: null, suspendedBy: null }).where(eq(U.id, uid));
      await setFlash("info", "User status toggled.");
      break;
    case "disable_2fa":
      await db.update(U).set({ twoFaEnabled: false, totpSecret: null }).where(eq(U.id, uid));
      await auditLog("2fa_disabled_by_admin", `Disabled 2FA for user #${uid}`, admin.id);
      await setFlash("success", "Two-factor authentication disabled for this member.");
      break;
    case "reset_password": {
      const pw = str(fd, "new_password");
      if (pw.length < 8) await setFlash("danger", "Password must be at least 8 characters.");
      else {
        await db.update(U).set({ password: await hashPassword(pw), passwordChangedAt: new Date() }).where(eq(U.id, uid));
        const [u] = await db.select({ f: U.firstName, l: U.lastName }).from(U).where(eq(U.id, uid));
        await auditLog("password_reset_by_admin", `Reset password for user #${uid}`, admin.id);
        // Unlike the PHP page, the new password is not echoed back into the page.
        await setFlash("success", `Password reset for ${u?.f} ${u?.l}. Share the new password with them securely.`);
      }
      break;
    }
    case "delete_user": {
      const blocker = await deleteBlocker(uid);
      if (blocker) await setFlash("danger", `Cannot delete — ${blocker}.`);
      else {
        const [u] = await db.select({ f: U.firstName, l: U.lastName, e: U.email }).from(U).where(eq(U.id, uid));
        if (await deleteUserCompletely(uid)) {
          await auditLog("user_delete", `Permanently deleted user #${uid} (${u?.e ?? "no email"})`, admin.id);
          await setFlash("success", `User ${u?.f} ${u?.l} has been permanently deleted.`);
        } else await setFlash("danger", "User not found.");
      }
      break;
    }
  }
  redirect(to);
}

export async function bulkUserAction(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const ids = fd.getAll("selected_ids").map(Number).filter((i) => i && i !== admin.id);
  const bulk = str(fd, "bulk_action");
  const db = await getDb();
  const U = schema.users;
  if (!ids.length) await setFlash("warning", "Select at least one user.");
  else if (bulk === "activate") {
    await db.update(U).set({ isActive: true, suspensionReason: null, suspendedAt: null, suspendedBy: null }).where(inArray(U.id, ids));
    await setFlash("success", `${ids.length} user(s) activated.`);
  } else if (bulk === "deactivate") {
    await db.update(U).set({ isActive: false }).where(inArray(U.id, ids));
    await setFlash("warning", `${ids.length} user(s) deactivated.`);
  } else if (bulk === "delete") {
    let deleted = 0;
    let skipped = 0;
    for (const id of ids) {
      if (await deleteBlocker(id)) skipped++;
      else if (await deleteUserCompletely(id)) deleted++;
    }
    await auditLog("bulk_user_delete", `Bulk-deleted ${deleted} user(s), skipped ${skipped}`, admin.id);
    await setFlash(skipped ? "warning" : "success", `${deleted} user(s) permanently deleted.${skipped ? ` ${skipped} user(s) skipped (active loans/guarantees).` : ""}`);
  } else if (bulk === "mark_paid") {
    const r = await bulkMarkPaid(ids, str(fd, "bulk_payment_type"), str(fd, "bulk_dues_period"), admin);
    await auditLog("bulk_mark_paid", `Marked ${r.marked} user(s) as paid (${r.paymentType}${r.paymentType === "dues" ? `, ${r.period}` : ""})`, admin.id);
    await setFlash("success", `${r.marked} user(s) marked as paid.`);
  } else await setFlash("warning", "Choose a bulk action.");
  redirect(back(fd, "/admin/users"));
}

export async function fixUnactivatedRegistrations(): Promise<void> {
  const admin = await requireRole("admin");
  const fixed = await backfillRegistrationActivations();
  await auditLog("backfill_registration_activation", `Activated ${fixed} member(s) whose registration payment predated the activation fix`, admin.id);
  await setFlash("success", `${fixed} member(s) activated who had already paid their registration fee.`);
  redirect("/admin/users");
}

// ── Bulk upload (admin) ──────────────────────────────────────────
export type BulkUploadState = { errors?: string[]; created?: number; skipped?: string[] };

function parseCsv(text: string): string[][] {
  const rows: string[][] = [];
  let row: string[] = [];
  let cell = "";
  let q = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (q) {
      if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; }
      else if (c === '"') q = false;
      else cell += c;
    } else if (c === '"') q = true;
    else if (c === ",") { row.push(cell); cell = ""; }
    else if (c === "\n" || c === "\r") {
      if (c === "\r" && text[i + 1] === "\n") i++;
      row.push(cell); rows.push(row); row = []; cell = "";
    } else cell += c;
  }
  if (cell !== "" || row.length) { row.push(cell); rows.push(row); }
  return rows;
}

export async function bulkUploadUsers(_: BulkUploadState, fd: FormData): Promise<BulkUploadState> {
  const admin = await requireRole("admin");
  const file = fd.get("csv_file") as File | null;
  if (!file || file.size === 0) return { errors: ["Please select a CSV file to upload."] };
  if (!file.name.toLowerCase().endsWith(".csv")) return { errors: ["Only .csv files are accepted."] };
  if (file.size > 5 * 1024 * 1024) return { errors: ["CSV file is too large (max 5 MB)."] };
  const rows = parseCsv((await file.text()).replace(/^﻿/, ""));
  if (rows.length && /first/i.test(rows[0][0] ?? "")) rows[0] = ["__header__"];
  const db = await getDb();
  const hash = await hashPassword("12345678"); // same default as PHP; members must change it at first login
  const skipped: string[] = [];
  const seen = new Set<string>();
  let created = 0;
  for (let i = 0; i < rows.length; i++) {
    const r = rows[i];
    if (r[0] === "__header__") continue;
    const first = (r[0] ?? "").trim();
    const last = (r[1] ?? "").trim();
    const phone = (r[2] ?? "").trim().replace(/[^0-9+]/g, "");
    const n = i + 1;
    if (!first && !last && !phone) continue;
    if (!first || !last) { skipped.push(`Row ${n}: missing first or last name.`); continue; }
    if (!phone) { skipped.push(`Row ${n}: missing phone number.`); continue; }
    if (seen.has(phone)) { skipped.push(`Row ${n}: duplicate phone ${phone} in this file.`); continue; }
    const [exists] = await db.select({ id: schema.users.id }).from(schema.users).where(eq(schema.users.phone, phone)).limit(1);
    if (exists) { skipped.push(`Row ${n}: phone ${phone} already exists.`); continue; }
    seen.add(phone);
    await db.insert(schema.users).values({ firstName: first, lastName: last, phone, password: hash, role: "member", isActive: true, emailVerified: true, mustChangePassword: true, country: "Nigeria" });
    created++;
  }
  await auditLog("bulk_user_upload", `Created ${created} users via bulk upload, skipped ${skipped.length}`, admin.id);
  return { created, skipped };
}

// ── Broadcast & bulk email (admin) ───────────────────────────────
export async function broadcastAction(_: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const title = str(fd, "title").slice(0, 120);
  const message = str(fd, "message").slice(0, 500);
  const type = ["info", "success", "warning", "danger"].includes(str(fd, "type")) ? str(fd, "type") : "info";
  const audience = ["all", "member", "financial_secretary", "nec_member", "admin"].includes(str(fd, "audience")) ? str(fd, "audience") : "all";
  const errors: string[] = [];
  if (!title) errors.push("Title is required.");
  if (!message) errors.push("Message is required.");
  if (errors.length) return { errors };
  const count = await broadcastNotification(title, message, str(fd, "link"), type, audience);
  await auditLog("broadcast_notification", `Sent "${title}" to ${count} user(s)`, admin.id);
  await setFlash("success", `Notification sent to ${count} member(s).`);
  redirect("/admin/broadcast");
}

export async function bulkEmailAction(_: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const subject = str(fd, "subject");
  const body = str(fd, "body");
  const errors: string[] = [];
  if (!subject) errors.push("Subject is required.");
  if (!body) errors.push("Message body is required.");
  if (errors.length) return { errors };

  const db = await getDb();
  const U = schema.users;
  const M = schema.memberships;
  const cols = { email: U.email, firstName: U.firstName, lastName: U.lastName };
  const today = todayLagos();
  const in30 = new Date(Date.now() + 30 * 86400_000).toISOString().slice(0, 10);
  let recipients: { email: string | null; firstName: string; lastName: string }[];
  switch (str(fd, "audience")) {
    case "active_members":
      recipients = await db.select(cols).from(U).innerJoin(M, eq(M.userId, U.id)).where(and(eq(M.status, "active"), eq(U.isActive, true)));
      break;
    case "unpaid_members":
      recipients = await db.select(cols).from(U).leftJoin(M, and(eq(M.userId, U.id), eq(M.status, "active"))).where(and(eq(U.role, "member"), eq(U.isActive, true), isNull(M.id)));
      break;
    case "expiring_30":
      recipients = await db.select(cols).from(U).innerJoin(M, eq(M.userId, U.id)).where(and(eq(M.status, "active"), gte(M.membershipExpiryDate, today), lte(M.membershipExpiryDate, in30), eq(U.isActive, true)));
      break;
    default:
      recipients = await db.select(cols).from(U).where(and(eq(U.role, "member"), eq(U.isActive, true)));
  }
  recipients = recipients.filter((r) => r.email);
  if (!recipients.length) {
    await setFlash("warning", "No recipients found for the selected audience.");
    redirect("/admin/bulk-email");
  }
  const r = await sendBulkEmail(recipients, subject, body);
  await auditLog("bulk_email", `Sent "${subject}" to ${r.sent} member(s), ${r.failed} failed`, admin.id);
  if (!r.configured) await setFlash("danger", "Email is not set up yet (SMTP settings are missing), so nothing was sent.");
  else await setFlash(r.failed ? "warning" : "success", `Email sent to ${r.sent} member(s).${r.failed ? ` ${r.failed} failed.` : ""}`);
  redirect("/admin/bulk-email");
}

// ── Reports (admin) ──────────────────────────────────────────────
export async function runCleanupAction(): Promise<void> {
  const admin = await requireRole("admin");
  const deleted = await cleanupStalePendingUsers(7);
  await auditLog("stale_cleanup", `Manual cleanup deleted ${deleted} stale pending account(s)`, admin.id);
  await setFlash(deleted ? "warning" : "success", deleted ? `Cleanup complete — ${deleted} stale pending account(s) deleted.` : "Cleanup ran — no stale pending accounts found.");
  redirect("/admin/reports");
}

// ── Settings (admin) ─────────────────────────────────────────────
const TEXT_SECTIONS: Record<string, string[]> = {
  branding: ["site_name", "site_email", "site_phone", "site_address", "developer_url"],
  social: ["facebook_url", "twitter_url", "instagram_url", "linkedin_url", "whatsapp_number", "whatsapp_group_link"],
  popup: ["welcome_popup_title", "welcome_popup_content"],
  payment: ["paystack_public_key", "bank_name", "account_number", "account_name", "registration_fee", "dues_monthly"],
  idcard: ["id_card_back_content"],
  member_access: ["recaptcha_site_key"],
  smtp: ["smtp_host", "smtp_port", "smtp_username", "smtp_from_email", "smtp_from_name", "smtp_encryption"],
};
const CHECKBOXES: Record<string, string[]> = {
  popup: ["welcome_popup_enabled"],
  payment: ["enable_paystack_payment", "enable_offline_payment"],
  member_access: ["allow_unpaid_election_apply", "allow_unpaid_vote", "allow_unpaid_committee_assign", "allow_member_nominations", "require_email_verification"],
};
/** Secret fields: only overwritten when a new value is typed (blank keeps the saved one). */
const SECRETS: Record<string, string[]> = {
  payment: ["paystack_secret_key"],
  member_access: ["recaptcha_secret_key"],
  smtp: ["smtp_password", "cron_key"],
};
const UPLOADS: Record<string, { field: string; folder: "logo" | "favicon" | "signatures" | "constitution"; types: string[]; label: string }[]> = {
  branding: [
    { field: "logo", folder: "logo", types: IMAGE_TYPES, label: "Logo" },
    { field: "favicon", folder: "favicon", types: IMAGE_TYPES, label: "Favicon" },
  ],
  idcard: [{ field: "president_signature", folder: "signatures", types: IMAGE_TYPES, label: "Signature" }],
  documents: [{ field: "constitution_pdf", folder: "constitution", types: ["application/pdf"], label: "Constitution" }],
};
const SECTION_NAMES: Record<string, string> = {
  branding: "Branding settings",
  social: "Social & WhatsApp settings",
  popup: "Welcome popup settings",
  payment: "Payment settings",
  idcard: "ID Card settings",
  documents: "Documents",
  member_access: "Member access settings",
  smtp: "SMTP email settings",
};

export async function saveSettingsAction(_: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const section = str(fd, "section");
  if (!SECTION_NAMES[section]) return { errors: ["Unknown settings section."] };
  const errors: string[] = [];
  for (const up of UPLOADS[section] ?? []) {
    const f = fd.get(up.field) as File | null;
    if (!f || f.size === 0) {
      if (section === "documents") errors.push("Please select a PDF file to upload.");
      continue;
    }
    const r = await saveUpload(up.folder, f, { allowed: up.types, maxBytes: MAX_UPLOAD_BYTES, private: false, label: up.types.includes("application/pdf") ? "PDF" : "JPG, PNG, GIF, WebP" });
    if (!r.ok) errors.push(`${up.label}: ${r.error}`);
    else {
      const old = await getSetting(up.field);
      await updateSetting(up.field, r.value);
      await deleteUpload(old);
    }
  }
  if (errors.length) return { errors };
  for (const k of TEXT_SECTIONS[section] ?? []) await updateSetting(k, str(fd, k));
  for (const k of CHECKBOXES[section] ?? []) await updateSetting(k, fd.get(k) ? "1" : "0");
  for (const k of SECRETS[section] ?? []) if (str(fd, k)) await updateSetting(k, str(fd, k));
  await auditLog("settings_updated", `Updated ${SECTION_NAMES[section]}`, admin.id);
  await setFlash("success", `${SECTION_NAMES[section]} saved.`);
  redirect(`/admin/settings?tab=${section}`);
}

export async function dangerResetAction(_: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  if (str(fd, "confirm_phrase") !== "RESET ALL DATA") return { errors: ["Confirmation phrase did not match. Nothing was deleted."] };
  const db = await getDb();
  const targets = await db.select({ id: schema.users.id }).from(schema.users).where(ne(schema.users.role, "admin"));
  for (const t of targets) await deleteUserCompletely(t.id);
  await db.delete(schema.payments);
  await auditLog("bulk_reset", `Reset: deleted ${targets.length} non-admin users and all payments`, admin.id);
  await setFlash("success", `Reset complete — ${targets.length} user(s) and all payment records were permanently deleted.`);
  redirect("/admin/settings?tab=danger");
}
