import "server-only";
import { and, eq, inArray, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { rowsOf } from "./staff";
import { todayLagos } from "./format";

// ── Committees (includes/committee_functions.php) ───────────────
export const COMMITTEE_STATUS = {
  active: { label: "Active", badge: "success", icon: "bi-check-circle-fill" },
  completed: { label: "Completed", badge: "info", icon: "bi-flag-fill" },
  dissolved: { label: "Dissolved", badge: "danger", icon: "bi-x-circle-fill" },
} as const;

/** Human-readable duration between two YYYY-MM-DD dates (end defaults to today), like committeeDuration(). */
export function committeeDuration(start: string, end?: string | null): string {
  const a = new Date(`${start}T00:00:00Z`);
  const b = new Date(`${end || todayLagos()}T00:00:00Z`);
  const [from, to] = a <= b ? [a, b] : [b, a];
  let y = to.getUTCFullYear() - from.getUTCFullYear();
  let m = to.getUTCMonth() - from.getUTCMonth();
  let d = to.getUTCDate() - from.getUTCDate();
  if (d < 0) {
    m -= 1;
    d += new Date(Date.UTC(to.getUTCFullYear(), to.getUTCMonth(), 0)).getUTCDate();
  }
  if (m < 0) {
    y -= 1;
    m += 12;
  }
  const s = (n: number) => (n > 1 ? "s" : "");
  if (y > 0) return `${y} yr${s(y)}${m > 0 ? `, ${m} mo` : ""}`;
  if (m > 0) return `${m} mo${s(m)}${d > 0 ? `, ${d} day${s(d)}` : ""}`;
  const days = Math.round((to.getTime() - from.getTime()) / 86_400_000);
  return `${days} day${days !== 1 ? "s" : ""}`;
}

export const isStaffRole = (role: string) => role === "admin" || role === "financial_secretary";

export async function isChair(userId: number, committeeId: number): Promise<boolean> {
  const db = await getDb();
  const M = schema.committeeMembers;
  const [r] = await db.select({ id: M.id }).from(M).where(and(eq(M.userId, userId), eq(M.committeeId, committeeId), eq(M.role, "chair"))).limit(1);
  return !!r;
}

export async function isCommitteeMember(userId: number, committeeId: number): Promise<boolean> {
  const db = await getDb();
  const M = schema.committeeMembers;
  const [r] = await db.select({ id: M.id }).from(M).where(and(eq(M.userId, userId), eq(M.committeeId, committeeId))).limit(1);
  return !!r;
}

/** Committees with member count and chair name; `onlyFor` limits to one member's active/completed committees. */
export async function listCommittees(opts: { status?: string; onlyFor?: number } = {}) {
  const db = await getDb();
  const where = [sql`true`];
  if (opts.status) where.push(sql`c.status = ${opts.status}`);
  if (opts.onlyFor) where.push(sql`c.status in ('active','completed') and exists (select 1 from committee_members x where x.committee_id = c.id and x.user_id = ${opts.onlyFor})`);
  const res = await db.execute(sql`
    select c.id, c.name, c.purpose, c.start_date::text as start_date, c.end_date::text as end_date, c.status,
           (select count(*) from committee_members where committee_id = c.id)::int as member_count,
           (select u2.first_name || ' ' || u2.last_name from committee_members cm2 join users u2 on u2.id = cm2.user_id
             where cm2.committee_id = c.id and cm2.role = 'chair' limit 1) as chair_name,
           (select count(*) from committee_reports where committee_id = c.id)::int as report_count
    from committees c
    where ${sql.join(where, sql` and `)}
    order by c.start_date desc, c.id desc`);
  return rowsOf<{ id: number; name: string; purpose: string | null; start_date: string; end_date: string | null; status: keyof typeof COMMITTEE_STATUS; member_count: number; chair_name: string | null; report_count: number }>(res);
}

export async function committeeMembersOf(committeeId: number) {
  const db = await getDb();
  const M = schema.committeeMembers;
  const U = schema.users;
  return db
    .select({
      id: M.id,
      userId: M.userId,
      role: M.role,
      joinedAt: M.joinedAt,
      firstName: U.firstName,
      lastName: U.lastName,
      email: U.email,
      phone: U.phone,
      department: U.department,
      graduationYear: U.graduationYear,
      state: U.state,
      membershipId: schema.memberships.membershipId,
    })
    .from(M)
    .innerJoin(U, eq(U.id, M.userId))
    .leftJoin(schema.memberships, eq(schema.memberships.userId, M.userId))
    .where(eq(M.committeeId, committeeId))
    .orderBy(sql`case ${M.role} when 'chair' then 0 else 1 end`, U.firstName);
}

export async function committeeReportsOf(committeeId: number) {
  const db = await getDb();
  const R = schema.committeeReports;
  const U = schema.users;
  return db
    .select({ id: R.id, title: R.title, filename: R.filename, originalName: R.originalName, uploadedAt: R.uploadedAt, firstName: U.firstName, lastName: U.lastName })
    .from(R)
    .innerJoin(U, eq(U.id, R.uploadedBy))
    .where(eq(R.committeeId, committeeId))
    .orderBy(sql`${R.uploadedAt} desc`);
}

/** Whether a stored committee-report file may be served to this user (committee members and staff). */
export async function canReadCommitteeFile(user: { id: number; role: string }, value: string): Promise<boolean> {
  if (isStaffRole(user.role)) return true;
  const db = await getDb();
  const R = schema.committeeReports;
  const rows = await db.select({ committeeId: R.committeeId }).from(R).where(eq(R.filename, value));
  if (!rows.length) return false;
  const M = schema.committeeMembers;
  const mine = await db
    .select({ id: M.id })
    .from(M)
    .where(and(eq(M.userId, user.id), inArray(M.committeeId, rows.map((r) => r.committeeId))))
    .limit(1);
  return mine.length > 0;
}

// ── Forum (includes/forum_functions.php) ────────────────────────
export const FORUM_POSTS_PER_PAGE = 20;
export const FORUM_TOPICS_PER_PAGE = 25;

export function forumSlug(title: string): string {
  const s = title
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9\s-]/g, "")
    .replace(/[\s-]+/g, "-")
    .replace(/^-+|-+$/g, "");
  return (s || "topic").slice(0, 300);
}

export const FORUM_ROLE_BADGE: Record<string, [string, string]> = {
  admin: ["Admin", "danger"],
  financial_secretary: ["Fin. Sec.", "warning text-dark"],
  nec_member: ["NEC", "info text-dark"],
  member: ["Member", "secondary"],
};

// ── Donations ────────────────────────────────────────────────────
export type CampaignRow = {
  id: number;
  title: string;
  description: string | null;
  target_amount: string;
  beneficiary_user_id: number | null;
  beneficiary_name: string | null;
  benef_first: string | null;
  benef_last: string | null;
  slug: string;
  deadline: string | null;
  show_donors: boolean;
  status: "active" | "closed" | "draft";
  created_at: string;
  raised: string;
  donors: number;
  withdrawn: string;
};

/** Campaigns with raised / donor / withdrawn totals. */
export async function listCampaigns(where: { statuses?: string[]; id?: number; slug?: string } = {}) {
  const db = await getDb();
  const conds = [sql`true`];
  if (where.statuses) conds.push(sql`dc.status in (${sql.join(where.statuses.map((s) => sql`${s}`), sql`, `)})`);
  if (where.id) conds.push(sql`dc.id = ${where.id}`);
  if (where.slug) conds.push(sql`dc.slug = ${where.slug}`);
  const res = await db.execute(sql`
    select dc.id, dc.title, dc.description, dc.target_amount::text as target_amount, dc.beneficiary_user_id, dc.beneficiary_name,
           bu.first_name as benef_first, bu.last_name as benef_last, dc.slug, dc.deadline::text as deadline, dc.show_donors,
           dc.status, dc.created_at::text as created_at,
           coalesce(ds.raised, 0)::text as raised, coalesce(ds.donors, 0)::int as donors, coalesce(dw.withdrawn, 0)::text as withdrawn
    from donation_campaigns dc
    left join users bu on bu.id = dc.beneficiary_user_id
    left join (select campaign_id, sum(amount) as raised, count(*) as donors from donation_payments where status = 'success' group by campaign_id) ds on ds.campaign_id = dc.id
    left join (select campaign_id, sum(amount) as withdrawn from donation_withdrawals group by campaign_id) dw on dw.campaign_id = dc.id
    where ${sql.join(conds, sql` and `)}
    order by case dc.status when 'active' then 0 when 'closed' then 1 else 2 end, dc.created_at desc`);
  return rowsOf<CampaignRow>(res).map((c) => ({ ...c, show_donors: c.show_donors === true || String(c.show_donors) === "t" }));
}

/** Derived numbers shown on campaign cards (available = raised − withdrawn, % of target). */
export function campaignFigures(c: CampaignRow) {
  const target = Number(c.target_amount);
  const raised = Number(c.raised);
  const withdrawn = Number(c.withdrawn);
  const available = Math.max(0, raised - withdrawn);
  const pct = target > 0 ? Math.min(100, Math.round((available / target) * 100)) : null;
  let deadlinePassed = false;
  let daysLeft: number | null = null;
  if (c.deadline) {
    const diff = Math.round((new Date(`${c.deadline}T00:00:00Z`).getTime() - new Date(`${todayLagos()}T00:00:00Z`).getTime()) / 86_400_000);
    if (diff < 0) deadlinePassed = true;
    else daysLeft = diff;
  }
  const beneficiary = c.beneficiary_user_id && c.benef_first ? { label: `${c.benef_first} ${c.benef_last ?? ""}`.trim(), type: "member" as const } : c.beneficiary_name ? { label: c.beneficiary_name, type: "project" as const } : { label: null, type: "general" as const };
  return { target, raised, withdrawn, available, pct, deadlinePassed, daysLeft, isClosed: c.status === "closed", goalMet: target > 0 && available >= target, canDonate: c.status === "active" && !deadlinePassed, beneficiary };
}
