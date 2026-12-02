"use server";

import { redirect } from "next/navigation";
import { revalidatePath } from "next/cache";
import { and, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { completeLogin, getUserById, hashPassword, requireUser, verifyPassword } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { verifyTotp } from "@/lib/totp";
import { verifySignedValue } from "@/lib/session";
import { regenerateMembershipIdIfPlaceholder } from "@/lib/location";
import { deleteUpload, IMAGE_TYPES, RECEIPT_TYPES, saveUpload, MAX_UPLOAD_BYTES } from "@/lib/storage";
import { asDuesPeriod, feeSettings, getMembership, hasPaidRegistration } from "@/lib/membership";
import { generateReference, paystackEnabled, paystackInitialize } from "@/lib/paystack";
import { getSetting, appUrl } from "@/lib/settings";
import { sendReceiptSubmittedEmail } from "@/lib/mailer";
import { auditLog } from "@/lib/security";

export type ActionState = { errors?: string[]; ok?: string };
const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const isEmail = (s: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s);

// ── 2FA (dashboard) ──────────────────────────────────────────────
export async function confirmTotpSetup(_: ActionState, fd: FormData): Promise<ActionState> {
  const user = await requireUser();
  const secret = await verifySignedValue("totp_setup", str(fd, "pending"));
  if (!secret || !verifyTotp(secret, str(fd, "totp_code"))) {
    return { errors: ["Invalid code. Make sure your device's clock is correct and try again."] };
  }
  const db = await getDb();
  await db.update(schema.users).set({ twoFaEnabled: true, totpSecret: secret }).where(eq(schema.users.id, user.id));
  await auditLog("2fa_enabled", "Authenticator app linked", user.id);
  await setFlash("success", "Authenticator app linked. Two-factor authentication is now active.");
  redirect("/dashboard");
}

export async function disableTwoFa(): Promise<void> {
  const user = await requireUser();
  const db = await getDb();
  await db.update(schema.users).set({ twoFaEnabled: false, totpSecret: null }).where(eq(schema.users.id, user.id));
  await auditLog("2fa_disabled", "2FA disabled", user.id);
  await setFlash("success", "2FA disabled.");
  redirect("/dashboard");
}

// ── Profile ──────────────────────────────────────────────────────
export async function updateProfile(_: ActionState, fd: FormData): Promise<ActionState> {
  const user = await requireUser();
  const rawCountry = str(fd, "country") || "Nigeria";
  const country = rawCountry === "Other" ? str(fd, "country_custom") || "Other" : rawCountry;
  const firstName = user.isDemo ? user.firstName : str(fd, "first_name");
  const lastName = user.isDemo ? user.lastName : str(fd, "last_name");
  const errors: string[] = [];
  if (!firstName) errors.push("First name is required.");
  if (!lastName) errors.push("Last name is required.");
  const dob = str(fd, "date_of_birth");
  if (dob && !/^\d{4}-\d{2}-\d{2}$/.test(dob)) errors.push("Please enter a valid date of birth.");
  if (errors.length) return { errors };

  const state = str(fd, "state");
  const db = await getDb();
  await db
    .update(schema.users)
    .set({
      firstName,
      lastName,
      phone: str(fd, "phone"),
      state,
      country,
      department: str(fd, "department"),
      graduationYear: str(fd, "graduation_year") ? Number(str(fd, "graduation_year")) : null,
      matricNumber: str(fd, "matric_number") || null,
      currentJobRole: str(fd, "current_job_role") || null,
      dateOfBirth: dob || null,
    })
    .where(eq(schema.users.id, user.id));
  await regenerateMembershipIdIfPlaceholder(user.id, state, country);
  await setFlash("success", "Profile updated successfully.");
  redirect("/profile");
}

export async function updateNextOfKin(_: ActionState, fd: FormData): Promise<ActionState> {
  const user = await requireUser();
  const nokEmail = str(fd, "nok_email");
  if (nokEmail && !isEmail(nokEmail)) return { errors: ["Please enter a valid email address for your next of kin."] };
  const db = await getDb();
  await db
    .update(schema.users)
    .set({
      nokName: str(fd, "nok_name") || null,
      nokRelationship: str(fd, "nok_relationship") || null,
      nokPhone: str(fd, "nok_phone") || null,
      nokEmail: nokEmail || null,
      nokAddress: str(fd, "nok_address") || null,
    })
    .where(eq(schema.users.id, user.id));
  await setFlash("success", "Next of kin details saved.");
  redirect("/profile#next-of-kin");
}

export async function changePassword(_: ActionState, fd: FormData): Promise<ActionState> {
  const user = await requireUser();
  if (user.isDemo) return { errors: ["Password changes are disabled for the demo account."] };
  const current = String(fd.get("current_password") ?? "");
  const next = String(fd.get("new_password") ?? "");
  const confirm = String(fd.get("confirm_password") ?? "");
  const errors: string[] = [];
  if (!(await verifyPassword(current, user.password))) errors.push("Current password is incorrect.");
  if (next.length < 8) errors.push("New password must be at least 8 characters.");
  if (next !== confirm) errors.push("New passwords do not match.");
  if (errors.length) return { errors };
  const db = await getDb();
  await db
    .update(schema.users)
    .set({ password: await hashPassword(next), passwordChangedAt: new Date() })
    .where(eq(schema.users.id, user.id));
  // Other devices are signed out; this one gets a fresh session.
  await completeLogin((await getUserById(user.id))!, "password_changed", "Password changed from profile");
  await setFlash("success", "Password changed successfully.");
  redirect("/profile");
}

export async function uploadAvatar(_: ActionState, fd: FormData): Promise<ActionState> {
  const user = await requireUser();
  const r = await saveUpload("avatars", fd.get("profile_picture") as File | null, {
    allowed: IMAGE_TYPES,
    maxBytes: 2 * 1024 * 1024,
    private: false,
    label: "JPEG, PNG, GIF, WebP (max 2 MB)",
  });
  if (!r.ok) return { errors: [r.error === "No file selected." ? "Please select an image to upload." : r.error] };
  const db = await getDb();
  await db.update(schema.users).set({ profilePicture: r.value }).where(eq(schema.users.id, user.id));
  await deleteUpload(user.profilePicture);
  await setFlash("success", "Profile picture updated.");
  redirect("/profile");
}

export async function removeAvatar(): Promise<void> {
  const user = await requireUser();
  const db = await getDb();
  await db.update(schema.users).set({ profilePicture: null }).where(eq(schema.users.id, user.id));
  await deleteUpload(user.profilePicture);
  await setFlash("success", "Profile picture removed.");
  redirect("/profile");
}

export async function uploadSignature(_: ActionState, fd: FormData): Promise<ActionState> {
  const user = await requireUser();
  const r = await saveUpload("member_signatures", fd.get("signature_image") as File | null, {
    allowed: IMAGE_TYPES,
    maxBytes: 2 * 1024 * 1024,
    private: true,
    label: "PNG, JPG, GIF, WebP (max 2 MB)",
  });
  if (!r.ok) return { errors: [r.error === "No file selected." ? "Please select an image of your signature." : r.error] };
  const db = await getDb();
  await db.update(schema.users).set({ signatureFile: r.value }).where(eq(schema.users.id, user.id));
  await deleteUpload(user.signatureFile);
  await setFlash("success", "Signature saved.");
  redirect("/profile#signature");
}

export async function removeSignature(): Promise<void> {
  const user = await requireUser();
  const db = await getDb();
  await db.update(schema.users).set({ signatureFile: null }).where(eq(schema.users.id, user.id));
  await deleteUpload(user.signatureFile);
  await setFlash("success", "Signature removed.");
  redirect("/profile#signature");
}

// ── Payments ─────────────────────────────────────────────────────
async function paymentContext() {
  const user = await requireUser();
  const membership = await getMembership(user.id);
  if (membership?.status === "active") {
    await setFlash("info", "Your membership is currently active. You can pay your next dues once it expires.");
    redirect("/dashboard");
  }
  const fees = await feeSettings();
  const type = (await hasPaidRegistration(user.id)) ? ("dues" as const) : ("registration" as const);
  return { user, fees, type };
}

export async function startPaystackPayment(_: ActionState, fd: FormData): Promise<ActionState> {
  const { user, fees, type } = await paymentContext();
  if (!(await paystackEnabled())) {
    await setFlash("danger", "Online payment is currently unavailable. Please choose another payment method.");
    redirect("/payment");
  }
  if (!user.email) return { errors: ["Add an email address to your profile before paying online."] };
  const period = type === "dues" ? asDuesPeriod(str(fd, "dues_period")) : null;
  const fee = period ? fees.periodAmounts[period] : fees.registrationFee;
  const reference = generateReference();
  const db = await getDb();
  await db.insert(schema.payments).values({
    userId: user.id,
    amount: fee.toFixed(2),
    method: "paystack",
    paymentType: type,
    duesPeriod: period,
    status: "pending",
    reference,
  });
  const r = await paystackInitialize(user.email, fee, reference, `${appUrl()}/payment/verify?reference=${encodeURIComponent(reference)}`);
  if (!r.ok) return { errors: [r.error] };
  redirect(r.authorizationUrl);
}

export async function submitOfflineReceipt(_: ActionState, fd: FormData): Promise<ActionState> {
  const { user, fees, type } = await paymentContext();
  if ((await getSetting("enable_offline_payment", "1")) !== "1") {
    await setFlash("danger", "Bank transfer payment is currently unavailable. Please choose another payment method.");
    redirect("/payment");
  }
  const period = type === "dues" ? asDuesPeriod(str(fd, "dues_period")) : null;
  const fee = period ? fees.periodAmounts[period] : fees.registrationFee;
  const up = await saveUpload("receipts", fd.get("receipt") as File | null, {
    allowed: RECEIPT_TYPES,
    maxBytes: MAX_UPLOAD_BYTES,
    private: true,
    label: "JPG, PNG, GIF, PDF",
  });
  if (!up.ok) return { errors: [up.error === "No file selected." ? "Please select a receipt file to upload." : up.error] };
  const db = await getDb();
  await db.insert(schema.payments).values({
    userId: user.id,
    amount: fee.toFixed(2),
    method: "offline",
    paymentType: type,
    duesPeriod: period,
    status: "pending",
    reference: generateReference(),
    receiptFile: up.value,
  });
  await sendReceiptSubmittedEmail(user);
  await setFlash("success", "Receipt uploaded successfully. Your payment is pending verification.");
  redirect("/dashboard");
}

// ── Notifications ────────────────────────────────────────────────
export async function markNotificationsRead(): Promise<void> {
  const user = await requireUser();
  const db = await getDb();
  await db
    .update(schema.notifications)
    .set({ isRead: true })
    .where(and(eq(schema.notifications.userId, user.id), eq(schema.notifications.isRead, false)));
  revalidatePath("/", "layout");
}
