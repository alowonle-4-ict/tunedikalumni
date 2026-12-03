"use server";

import { randomBytes } from "node:crypto";
import { redirect } from "next/navigation";
import { and, count, eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { auditLog } from "@/lib/security";
import { deleteUpload, IMAGE_TYPES, MAX_UPLOAD_BYTES, saveUpload } from "@/lib/storage";
import { naira, parseWall, todayLagos } from "@/lib/format";
import { forumSlug } from "@/lib/community";
import { getSetting } from "@/lib/settings";

export type PanelState = { errors?: string[]; ok?: string };
const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;
const isDate = (s: string) => /^\d{4}-\d{2}-\d{2}$/.test(s);
const amount = (fd: FormData, k: string) => Math.max(0, Number(str(fd, k).replace(/,/g, "")) || 0);

// ── Announcements ────────────────────────────────────────────────
export async function createAnnouncement(_s: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const title = str(fd, "title");
  const body = str(fd, "body");
  const p = str(fd, "priority");
  const priority = p === "urgent" || p === "important" ? p : "normal";
  if (!title || !body) return { errors: ["Title and body are required."] };
  const db = await getDb();
  await db.insert(schema.announcements).values({
    title: title.slice(0, 255),
    body,
    priority,
    publishedAt: parseWall(str(fd, "published_at")),
    expiresAt: parseWall(str(fd, "expires_at")),
    createdBy: admin.id,
  });
  await auditLog("announcement_created", `Created announcement: ${title}`, admin.id);
  await setFlash("success", "Announcement published.");
  redirect("/admin/announcements");
}

export async function deleteAnnouncement(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const id = num(fd, "announcement_id");
  if (id) {
    const db = await getDb();
    await db.delete(schema.announcements).where(eq(schema.announcements.id, id));
    await auditLog("announcement_deleted", `Deleted announcement #${id}`, admin.id);
    await setFlash("success", "Announcement deleted.");
  }
  redirect("/admin/announcements");
}

// ── Events ───────────────────────────────────────────────────────
export async function createEvent(_s: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const title = str(fd, "title");
  const eventDate = parseWall(str(fd, "event_date"));
  if (!title || !eventDate) return { errors: ["Title and date are required."] };
  const isRsvp = fd.get("is_rsvp") === "on" || fd.get("is_rsvp") === "1";
  let image: string | null = null;
  const file = fd.get("image") as File | null;
  if (file && file.size > 0) {
    const up = await saveUpload("events", file, { allowed: IMAGE_TYPES, maxBytes: MAX_UPLOAD_BYTES, private: false, label: "JPG, PNG, GIF, WebP" });
    if (!up.ok) return { errors: [up.error] };
    image = up.value;
  }
  const db = await getDb();
  await db.insert(schema.events).values({
    title: title.slice(0, 255),
    description: str(fd, "description") || null,
    location: str(fd, "location").slice(0, 500) || null,
    eventDate,
    endDate: parseWall(str(fd, "end_date")),
    image,
    isRsvp,
    maxRsvp: isRsvp && num(fd, "max_rsvp") > 0 ? Math.floor(num(fd, "max_rsvp")) : null,
    createdBy: admin.id,
  });
  await auditLog("event_created", `Created event: ${title}`, admin.id);
  await setFlash("success", "Event created.");
  redirect("/admin/events");
}

export async function eventAction(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const id = num(fd, "event_id");
  const action = str(fd, "action");
  const db = await getDb();
  const E = schema.events;
  if (id && action === "delete") {
    const [ev] = await db.delete(E).where(eq(E.id, id)).returning({ image: E.image });
    if (ev) {
      await deleteUpload(ev.image);
      await auditLog("event_deleted", `Deleted event #${id}`, admin.id);
      await setFlash("success", "Event deleted.");
    }
  }
  if (id && action === "change_status") {
    const status = str(fd, "status");
    if (status === "upcoming" || status === "ongoing" || status === "past" || status === "cancelled") {
      await db.update(E).set({ status }).where(eq(E.id, id));
      await setFlash("success", "Event status updated.");
    }
  }
  redirect("/admin/events");
}

// ── Committees ───────────────────────────────────────────────────
type CommitteeStatus = "active" | "completed" | "dissolved";
const COMMITTEE_STATUSES: CommitteeStatus[] = ["active", "completed", "dissolved"];

export async function createCommittee(_s: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const name = str(fd, "name");
  const startDate = str(fd, "start_date");
  const endDate = str(fd, "end_date");
  if (!name || !isDate(startDate)) return { errors: ["Name and start date are required."] };
  const db = await getDb();
  await db.transaction(async (tx) => {
    const [c] = await tx
      .insert(schema.committees)
      .values({ name: name.slice(0, 255), purpose: str(fd, "purpose") || null, startDate, endDate: isDate(endDate) ? endDate : null, status: "active", createdBy: admin.id })
      .returning({ id: schema.committees.id });
    // Every active admin is enrolled in a new committee, as in PHP.
    await tx.execute(sql`
      insert into committee_members (committee_id, user_id, role, joined_at)
      select ${c.id}, id, 'member', ${todayLagos()}::date from users where role = 'admin' and is_active = true
      on conflict (committee_id, user_id) do nothing`);
  });
  await auditLog("committee_created", `Created committee: ${name}`, admin.id);
  await setFlash("success", `Committee "${name}" created.`);
  redirect("/admin/committees");
}

export async function committeesListAction(fd: FormData): Promise<void> {
  await requireRole("admin");
  const action = str(fd, "action");
  const id = num(fd, "committee_id");
  const db = await getDb();
  const C = schema.committees;
  if (action === "delete" && id) {
    const [{ n }] = await db.select({ n: count() }).from(schema.committeeMembers).where(eq(schema.committeeMembers.committeeId, id));
    if (n === 0) {
      await db.delete(C).where(eq(C.id, id));
      await setFlash("success", "Committee deleted.");
    } else {
      await setFlash("danger", "Cannot delete a committee that has members. Remove all members first.");
    }
  }
  if (action === "sync_admins") {
    const res = await db.execute(sql`
      insert into committee_members (committee_id, user_id, role, joined_at)
      select c.id, u.id, 'member', ${todayLagos()}::date
      from committees c cross join users u
      where c.status = 'active' and u.role = 'admin' and u.is_active = true
      on conflict (committee_id, user_id) do nothing
      returning id`);
    const added = Array.isArray(res) ? res.length : ((res as { rows?: unknown[] }).rows?.length ?? 0);
    await setFlash("success", `Sync complete — ${added} enrolment(s) added.`);
  }
  if (action === "change_status" && id) {
    const status = str(fd, "status") as CommitteeStatus;
    if (COMMITTEE_STATUSES.includes(status)) {
      await db.update(C).set({ status }).where(eq(C.id, id));
      await setFlash("success", "Committee status updated.");
    }
  }
  redirect("/admin/committees");
}

export async function committeeViewAction(fd: FormData): Promise<void> {
  await requireRole("admin");
  const id = num(fd, "committee_id");
  const action = str(fd, "action");
  const db = await getDb();
  const C = schema.committees;
  const M = schema.committeeMembers;
  const [committee] = await db.select({ id: C.id }).from(C).where(eq(C.id, id)).limit(1);
  if (!committee) {
    await setFlash("danger", "Committee not found.");
    redirect("/admin/committees");
  }

  if (action === "edit") {
    const name = str(fd, "name");
    const startDate = str(fd, "start_date");
    const endDate = str(fd, "end_date");
    if (name && isDate(startDate)) {
      await db.update(C).set({ name: name.slice(0, 255), purpose: str(fd, "purpose") || null, startDate, endDate: isDate(endDate) ? endDate : null }).where(eq(C.id, id));
      await setFlash("success", "Committee details updated.");
    } else {
      await setFlash("danger", "Name and start date are required.");
    }
  }
  if (action === "change_status") {
    const status = str(fd, "status") as CommitteeStatus;
    if (COMMITTEE_STATUSES.includes(status)) {
      await db.update(C).set({ status }).where(eq(C.id, id));
      await setFlash("success", `Status updated to ${status[0].toUpperCase() + status.slice(1)}.`);
    }
  }
  if (action === "add_member") {
    const userId = num(fd, "user_id");
    const role = str(fd, "member_role") === "chair" ? "chair" : "member";
    const joined = str(fd, "joined_at");
    const joinedAt = isDate(joined) ? joined : todayLagos();
    const eligible =
      userId > 0 &&
      ((await getSetting("allow_unpaid_committee_assign", "0")) === "1" ||
        (await db.select({ id: schema.memberships.id }).from(schema.memberships).where(and(eq(schema.memberships.userId, userId), eq(schema.memberships.status, "active"))).limit(1)).length > 0);
    if (userId > 0 && !eligible) await setFlash("danger", "Only members with an active membership can be assigned (see Settings → member access).");
    if (eligible) {
      await db.transaction(async (tx) => {
        // Only one chair: demote the current one first.
        if (role === "chair") await tx.update(M).set({ role: "member" }).where(and(eq(M.committeeId, id), eq(M.role, "chair")));
        await tx
          .insert(M)
          .values({ committeeId: id, userId, role, joinedAt })
          .onConflictDoUpdate({ target: [M.committeeId, M.userId], set: { role, joinedAt } });
      });
      await setFlash("success", "Member assigned to committee.");
    }
  }
  if (action === "set_chair") {
    const memberId = num(fd, "member_id");
    if (memberId > 0) {
      await db.transaction(async (tx) => {
        await tx.update(M).set({ role: "member" }).where(and(eq(M.committeeId, id), eq(M.role, "chair")));
        await tx.update(M).set({ role: "chair" }).where(and(eq(M.id, memberId), eq(M.committeeId, id)));
      });
      await setFlash("success", "Chair updated.");
    }
  }
  if (action === "remove_member") {
    const memberId = num(fd, "member_id");
    if (memberId > 0) {
      await db.delete(M).where(and(eq(M.id, memberId), eq(M.committeeId, id)));
      await setFlash("success", "Member removed from committee.");
    }
  }
  if (action === "delete_report") {
    const R = schema.committeeReports;
    const [r] = await db.delete(R).where(and(eq(R.id, num(fd, "report_id")), eq(R.committeeId, id))).returning({ filename: R.filename });
    if (r) {
      await deleteUpload(r.filename);
      await setFlash("success", "Report deleted.");
    }
  }
  redirect(`/admin/committees/${id}`);
}

// ── Forum ────────────────────────────────────────────────────────
export async function forumAdminAction(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const action = str(fd, "action");
  const db = await getDb();
  const FC = schema.forumCategories;
  const T = schema.forumTopics;
  const name = str(fd, "name").slice(0, 100);
  const icon = /^bi-[a-z0-9-]+$/.test(str(fd, "icon")) ? str(fd, "icon") : "bi-chat-dots-fill";
  const order = Math.max(-32768, Math.min(32767, Math.trunc(num(fd, "display_order"))));

  if (action === "create_category") {
    if (!name) await setFlash("danger", "Category name is required.");
    else {
      let slug = forumSlug(name).slice(0, 100);
      const [taken] = await db.select({ id: FC.id }).from(FC).where(eq(FC.slug, slug)).limit(1);
      if (taken) slug = `${slug}-${Math.floor(Date.now() / 1000)}`;
      await db.insert(FC).values({ name, description: str(fd, "description") || null, slug, icon, displayOrder: order, createdBy: admin.id });
      await setFlash("success", "Category created.");
    }
  }
  if (action === "edit_category") {
    const id = num(fd, "category_id");
    if (id && name) {
      await db.update(FC).set({ name, description: str(fd, "description") || null, icon, displayOrder: order }).where(eq(FC.id, id));
      await setFlash("success", "Category updated.");
    }
  }
  if (action === "delete_category") {
    const id = num(fd, "category_id");
    const [{ n }] = await db.select({ n: count() }).from(T).where(eq(T.categoryId, id));
    if (n > 0) await setFlash("danger", "Cannot delete a category that has topics. Delete all topics first.");
    else if (id) {
      await db.delete(FC).where(eq(FC.id, id));
      await setFlash("success", "Category deleted.");
    }
  }
  const tid = num(fd, "topic_id");
  if (tid && action === "delete_topic") {
    await db.delete(T).where(eq(T.id, tid));
    await setFlash("success", "Topic deleted.");
  }
  if (tid && action === "toggle_pin") await db.update(T).set({ isPinned: sql`not ${T.isPinned}` }).where(eq(T.id, tid));
  if (tid && action === "toggle_lock") await db.update(T).set({ isLocked: sql`not ${T.isLocked}` }).where(eq(T.id, tid));
  redirect("/admin/forum");
}

// ── Donations ────────────────────────────────────────────────────
export async function createCampaign(_s: PanelState, fd: FormData): Promise<PanelState> {
  const admin = await requireRole("admin");
  const title = str(fd, "title");
  if (!title) return { errors: ["Campaign title is required."] };
  const benefType = str(fd, "beneficiary_type");
  const deadline = str(fd, "deadline");
  const db = await getDb();
  const DC = schema.donationCampaigns;
  let slug = "";
  for (;;) {
    slug = randomBytes(6).toString("hex");
    const [taken] = await db.select({ id: DC.id }).from(DC).where(eq(DC.slug, slug)).limit(1);
    if (!taken) break;
  }
  await db.insert(DC).values({
    title: title.slice(0, 255),
    description: str(fd, "description") || null,
    targetAmount: String(amount(fd, "target_amount")),
    beneficiaryUserId: benefType === "member" ? num(fd, "beneficiary_user_id") || null : null,
    beneficiaryName: benefType === "project" ? str(fd, "beneficiary_name").slice(0, 255) || null : null,
    slug,
    deadline: isDate(deadline) ? deadline : null,
    showDonors: fd.get("show_donors") === "on",
    status: str(fd, "status") === "draft" ? "draft" : "active",
    createdBy: admin.id,
  });
  await auditLog("campaign_created", `Created donation campaign: ${title}`, admin.id);
  await setFlash("success", `Campaign "${title}" created successfully.`);
  redirect("/admin/donations");
}

export async function campaignListAction(fd: FormData): Promise<void> {
  await requireRole("admin");
  const id = num(fd, "campaign_id");
  const action = str(fd, "action");
  const db = await getDb();
  const DC = schema.donationCampaigns;
  const [c] = await db.select({ status: DC.status, title: DC.title }).from(DC).where(eq(DC.id, id)).limit(1);
  if (c && action === "toggle_status") {
    const status = c.status === "active" ? "closed" : "active";
    await db.update(DC).set({ status }).where(eq(DC.id, id));
    await setFlash("success", `Campaign status updated to ${status[0].toUpperCase() + status.slice(1)}.`);
  }
  if (c && action === "delete") {
    const DP = schema.donationPayments;
    const [{ n }] = await db.select({ n: count() }).from(DP).where(and(eq(DP.campaignId, id), eq(DP.status, "success")));
    if (n > 0) {
      await setFlash("danger", "Cannot delete a campaign that has received donations. Close it instead.");
    } else {
      await db.delete(DC).where(eq(DC.id, id));
      await setFlash("success", `Campaign "${c.title}" deleted.`);
    }
  }
  redirect("/admin/donations");
}

export async function campaignViewAction(fd: FormData): Promise<void> {
  const admin = await requireRole("admin");
  const id = num(fd, "campaign_id");
  const action = str(fd, "action");
  const db = await getDb();
  const DC = schema.donationCampaigns;
  const DP = schema.donationPayments;
  const [c] = await db.select({ id: DC.id }).from(DC).where(eq(DC.id, id)).limit(1);
  if (!c) {
    await setFlash("danger", "Campaign not found.");
    redirect("/admin/donations");
  }
  if (action === "manual_donation") {
    const donorName = str(fd, "donor_name");
    const donorEmail = str(fd, "donor_email");
    const amt = amount(fd, "amount");
    if (!donorName || !donorEmail || amt <= 0) await setFlash("danger", "Donor name, email, and a valid amount are required.");
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(donorEmail)) await setFlash("danger", "Please enter a valid email address.");
    else {
      await db.insert(DP).values({
        campaignId: id,
        donorName: donorName.slice(0, 255),
        donorEmail: donorEmail.slice(0, 255),
        amount: String(amt),
        reference: `MANUAL-DON-${randomBytes(5).toString("hex").toUpperCase()}-${Math.floor(Date.now() / 1000)}`,
        method: "manual",
        status: "success",
        message: str(fd, "notes") || null,
        isAnonymous: fd.get("is_anonymous") === "on",
        recordedBy: admin.id,
      });
      await auditLog("donation_recorded", `Recorded manual donation of ${naira(amt)} from ${donorName} (campaign #${id})`, admin.id);
      await setFlash("success", `Manual donation of ${naira(amt)} recorded for ${donorName}.`);
    }
  }
  if (action === "delete_donation") {
    const did = num(fd, "donation_id");
    if (did) {
      await db.delete(DP).where(and(eq(DP.id, did), eq(DP.campaignId, id)));
      await auditLog("donation_deleted", `Deleted donation record #${did} (campaign #${id})`, admin.id);
      await setFlash("success", "Donation record removed.");
    }
  }
  if (action === "withdraw") {
    const amt = amount(fd, "withdraw_amount");
    if (amt <= 0) await setFlash("danger", "Please enter a valid withdrawal amount.");
    else {
      await db.insert(schema.donationWithdrawals).values({ campaignId: id, amount: String(amt), notes: str(fd, "withdraw_notes") || null, withdrawnBy: admin.id });
      await auditLog("donation_withdrawal", `Recorded withdrawal of ${naira(amt)} (campaign #${id})`, admin.id);
      await setFlash("success", `Withdrawal of ${naira(amt)} recorded.`);
    }
  }
  if (action === "edit_campaign") {
    const title = str(fd, "title");
    const deadline = str(fd, "deadline");
    const s = str(fd, "status");
    if (!title) await setFlash("danger", "Campaign title is required.");
    else {
      await db
        .update(DC)
        .set({
          title: title.slice(0, 255),
          description: str(fd, "description") || null,
          targetAmount: String(amount(fd, "target_amount")),
          deadline: isDate(deadline) ? deadline : null,
          showDonors: fd.get("show_donors") === "on",
          status: s === "closed" || s === "draft" ? s : "active",
        })
        .where(eq(DC.id, id));
      await setFlash("success", "Campaign updated.");
    }
  }
  redirect(`/admin/donations/${id}`);
}
