import "server-only";
import ExcelJS from "exceljs";
import { and, asc, desc, eq, gte, lte, sql, type SQL } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { rowsOf } from "./staff";
import { fmtWall, todayLagos } from "./format";
import { candidatesFor, electionState, listPositions } from "./elections";

/**
 * Report downloads (port of includes/export_handler.php + api/export_*.php).
 * Same report types and columns; XLSX by default, CSV with format=csv.
 */
type Cell = string | number;
type Block = { heading?: Cell[]; rows: Cell[][] };

const d = (v: Date | string | null | undefined, withTime = false) => {
  if (!v) return "—";
  const date = typeof v === "string" ? new Date(v.length === 10 ? `${v}T12:00:00Z` : v) : v;
  const o: Intl.DateTimeFormatOptions = { day: "2-digit", month: "short", year: "numeric", timeZone: "Africa/Lagos", ...(withTime ? { hour: "2-digit", minute: "2-digit", hour12: false } : {}) };
  return date.toLocaleString("en-GB", o).replace(",", "");
};
const money = (v: unknown) => Number(v ?? 0).toFixed(2);
/** Day range in Lagos time, inclusive, as UTC instants for comparing timestamptz columns. */
const range = (from: string, to: string) => ({ start: new Date(`${from}T00:00:00+01:00`), end: new Date(`${to}T23:59:59.999+01:00`) });
const validDate = (s: string | null, fallback: string) => (s && /^\d{4}-\d{2}-\d{2}$/.test(s) ? s : fallback);

export async function buildReport(params: URLSearchParams): Promise<{ title: string; filename: string; blocks: Block[] } | null> {
  const db = await getDb();
  const type = params.get("type") ?? "payments";
  const today = todayLagos();
  const from = validDate(params.get("from"), `${today.slice(0, 8)}01`);
  const to = validDate(params.get("to"), today);
  const now = d(new Date(), true);
  const { start, end } = range(from, to);
  const P = schema.payments;
  const U = schema.users;
  const M = schema.memberships;

  if (type === "payments") {
    const status = params.get("status") ?? "";
    const where: SQL[] = [gte(P.createdAt, start), lte(P.createdAt, end)];
    if (["pending", "success", "rejected", "failed"].includes(status)) where.push(eq(P.status, status as "pending"));
    const rows = await db
      .select({ p: P, first: U.firstName, last: U.lastName, email: U.email, phone: U.phone, state: U.state, mid: M.membershipId, af: sql<string | null>`a.first_name`, al: sql<string | null>`a.last_name` })
      .from(P)
      .innerJoin(U, eq(U.id, P.userId))
      .leftJoin(M, eq(M.userId, P.userId))
      .leftJoin(sql`users a`, sql`a.id = ${P.approvedBy}`)
      .where(and(...where))
      .orderBy(desc(P.createdAt));
    const inPeriod = await db.select({ status: P.status, method: P.method, amount: P.amount }).from(P).where(and(gte(P.createdAt, start), lte(P.createdAt, end)));
    const ok = inPeriod.filter((r) => r.status === "success");
    const sum = (xs: typeof inPeriod) => xs.reduce((a, r) => a + Number(r.amount), 0);
    return {
      title: "Payments Report",
      filename: `payments_${from}_to_${to}`,
      blocks: [
        { heading: ["TUNEDIK — Payments Report"], rows: [[`Period: ${from} to ${to}    Exported: ${now}`]] },
        {
          heading: ["Summary"],
          rows: [
            ["Total Transactions", inPeriod.length],
            ["Total Revenue (₦)", money(sum(ok))],
            ["Online (Paystack)", money(sum(ok.filter((r) => r.method === "paystack")))],
            ["Offline / Manual", money(sum(ok.filter((r) => r.method !== "paystack")))],
            ["Pending", inPeriod.filter((r) => r.status === "pending").length],
            ["Rejected", inPeriod.filter((r) => r.status === "rejected").length],
          ],
        },
        {
          heading: ["#", "Reference", "Member Name", "Email", "Phone", "State", "Membership ID", "Amount (₦)", "Method", "Status", "Notes", "Approved By", "Approved At", "Date"],
          rows: rows.map((r, i) => [i + 1, r.p.reference ?? "", `${r.first} ${r.last}`, r.email ?? "", r.phone ?? "", r.state ?? "", r.mid ?? "", money(r.p.amount), r.p.method, r.p.status, r.p.notes ?? "", r.af ? `${r.af} ${r.al}` : "—", d(r.p.approvedAt, true), d(r.p.createdAt, true)]),
        },
      ],
    };
  }

  if (type === "members") {
    const ms = params.get("mem_status") ?? "";
    const where: SQL[] = [eq(U.role, "member")];
    if (["active", "expired", "pending"].includes(ms)) where.push(eq(M.status, ms as "active"));
    const rows = await db
      .select({
        u: U,
        mid: M.membershipId,
        status: M.status,
        start: M.membershipStartDate,
        expiry: M.membershipExpiryDate,
        paid: sql<number>`(SELECT count(*)::int FROM payments p WHERE p.user_id = "users"."id" AND p.status = 'success')`,
        total: sql<string>`(SELECT coalesce(sum(p.amount),0) FROM payments p WHERE p.user_id = "users"."id" AND p.status = 'success')`,
      })
      .from(U)
      .leftJoin(M, eq(M.userId, U.id))
      .where(and(...where))
      .orderBy(asc(U.firstName), asc(U.lastName));
    return {
      title: "Members Report",
      filename: `members_report_${today}`,
      blocks: [
        { heading: ["TUNEDIK — Members Report"], rows: [[`Exported: ${now}`]] },
        {
          heading: ["#", "First Name", "Last Name", "Email", "Phone", "State", "Country", "Department", "Graduation Year", "Membership ID", "Status", "Start Date", "Expiry Date", "Payments Made", "Total Paid (₦)", "Registered On"],
          rows: rows.map((r, i) => [i + 1, r.u.firstName, r.u.lastName, r.u.email ?? "", r.u.phone ?? "", r.u.state ?? "", r.u.country, r.u.department ?? "", r.u.graduationYear ?? "", r.mid ?? "", r.status ?? "Not activated", d(r.start), d(r.expiry), r.paid, money(r.total), d(r.u.createdAt)]),
        },
      ],
    };
  }

  if (type === "donations") {
    const C = schema.donationCampaigns;
    const DP = schema.donationPayments;
    const camps = rowsOf<{ title: string; status: string; target_amount: string; deadline: string | null; raised: string; donors: number }>(
      await db.execute(sql`
        SELECT dc.title, dc.status, dc.target_amount, dc.deadline,
               coalesce(sum(dp.amount) FILTER (WHERE dp.status = 'success'), 0) AS raised,
               count(dp.id) FILTER (WHERE dp.status = 'success')::int AS donors
        FROM donation_campaigns dc LEFT JOIN donation_payments dp ON dp.campaign_id = dc.id
        GROUP BY dc.id ORDER BY dc.created_at DESC`),
    );
    const dons = await db
      .select({ dp: DP, title: C.title, bn: C.beneficiaryName, bf: sql<string | null>`bu.first_name`, bl: sql<string | null>`bu.last_name` })
      .from(DP)
      .innerJoin(C, eq(C.id, DP.campaignId))
      .leftJoin(sql`users bu`, sql`bu.id = ${C.beneficiaryUserId}`)
      .where(and(gte(DP.createdAt, start), lte(DP.createdAt, end), eq(DP.status, "success")))
      .orderBy(desc(DP.createdAt));
    return {
      title: "Donations Report",
      filename: `donations_${from}_to_${to}`,
      blocks: [
        { heading: ["TUNEDIK — Donations Report"], rows: [[`Period: ${from} to ${to}    Exported: ${now}`]] },
        { heading: ["Campaign Title", "Status", "Target (₦)", "Raised (₦)", "Donors", "Deadline"], rows: camps.map((c) => [c.title, c.status, money(c.target_amount), money(c.raised), Number(c.donors), c.deadline ? d(c.deadline) : "No deadline"]) },
        {
          heading: ["#", "Campaign", "Beneficiary", "Donor Name", "Donor Email", "Amount (₦)", "Method", "Anonymous", "Message", "Date"],
          rows: dons.map((r, i) => [i + 1, r.title, r.bf ? `${r.bf} ${r.bl}` : r.bn || "General", r.dp.isAnonymous ? "Anonymous" : r.dp.donorName, r.dp.isAnonymous ? "—" : r.dp.donorEmail, money(r.dp.amount), r.dp.method, r.dp.isAnonymous ? "Yes" : "No", r.dp.message ?? "", d(r.dp.createdAt)]),
        },
      ],
    };
  }

  if (type === "expiring") {
    const days = Math.max(1, Number(params.get("days") ?? 30) || 30);
    const until = new Date(Date.now() + days * 86400_000).toLocaleDateString("en-CA", { timeZone: "Africa/Lagos" });
    const rows = await db
      .select({ first: U.firstName, last: U.lastName, email: U.email, phone: U.phone, state: U.state, mid: M.membershipId, expiry: M.membershipExpiryDate })
      .from(M)
      .innerJoin(U, eq(U.id, M.userId))
      .where(and(eq(M.status, "active"), gte(M.membershipExpiryDate, today), lte(M.membershipExpiryDate, until)))
      .orderBy(asc(M.membershipExpiryDate));
    const left = (e: string | null) => (e ? Math.round((new Date(`${e}T00:00:00Z`).getTime() - new Date(`${today}T00:00:00Z`).getTime()) / 86400_000) : 0);
    return {
      title: "Expiring Memberships",
      filename: `expiring_memberships_${today}`,
      blocks: [
        { heading: ["TUNEDIK — Expiring Memberships"], rows: [[`Members expiring within ${days} days    Exported: ${now}`]] },
        { heading: ["#", "Name", "Email", "Phone", "State", "Membership ID", "Expiry Date", "Days Left"], rows: rows.map((r, i) => [i + 1, `${r.first} ${r.last}`, r.email ?? "", r.phone ?? "", r.state ?? "", r.mid, d(r.expiry), left(r.expiry)]) },
      ],
    };
  }
  if (type === "elections") {
    const positions = await listPositions();
    const cands = await candidatesFor(positions.map((p) => p.id));
    const blocks: Block[] = [{ heading: ["TUNEDIK — Election Results Report"], rows: [[`Generated: ${now}`]] }];
    for (const p of positions) {
      const state = electionState(p);
      const list = cands.filter((c) => c.positionId === p.id);
      const total = list.reduce((a, c) => a + c.votes, 0);
      const tie = list.length > 1 && list[0].votes === list[1].votes;
      blocks.push({
        heading: [`Position: ${p.title}`],
        rows: [[`State: ${state}`], ["Application Period:", `${fmtWall(p.applicationStart)} – ${fmtWall(p.applicationEnd)}`], ["Voting Period:", `${fmtWall(p.votingStart)} – ${fmtWall(p.votingEnd)}`], [`Total Votes: ${total}`]],
      });
      if (list.length)
        blocks.push({
          heading: ["#", "Candidate", "Membership ID", "State", "Votes", "Share (%)", "Winner"],
          rows: list.map((c, i) => [i + 1, `${c.firstName} ${c.lastName}`.trim(), c.membershipId ?? "—", c.state ?? "—", c.votes, total ? Math.round((c.votes / total) * 1000) / 10 : 0, i === 0 && state === "ended" && c.votes > 0 && !tie ? "Yes" : ""]),
        });
    }
    return { title: "Election Results", filename: `election_results_${today}`, blocks };
  }
  return null;
}

export async function reportResponse(params: URLSearchParams): Promise<Response> {
  const report = await buildReport(params);
  if (!report) return new Response("Unknown report type.", { status: 400 });
  if (params.get("format") === "csv") {
    // Plain CSV of the main table (like the PHP api/export_*.php links).
    const main = report.blocks[report.blocks.length - 1];
    const esc = (v: Cell) => `"${String(v).replace(/"/g, '""')}"`;
    const csv = [main.heading ?? [], ...main.rows].map((r) => r.map(esc).join(",")).join("\r\n");
    return new Response("﻿" + csv, {
      headers: { "Content-Type": "text/csv; charset=utf-8", "Content-Disposition": `attachment; filename="${report.filename}.csv"`, "Cache-Control": "no-store" },
    });
  }
  const wb = new ExcelJS.Workbook();
  const ws = wb.addWorksheet(report.title.slice(0, 31));
  for (const b of report.blocks) {
    if (b.heading) {
      const row = ws.addRow(b.heading);
      row.font = { bold: true, color: { argb: "FFFFFFFF" } };
      row.eachCell((c) => (c.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF0D3B6E" } }));
    }
    for (const r of b.rows) ws.addRow(r);
    ws.addRow([]);
  }
  ws.columns.forEach((col) => {
    let w = 10;
    col.eachCell?.({ includeEmpty: false }, (c) => (w = Math.min(50, Math.max(w, String(c.value ?? "").length + 2))));
    col.width = w;
  });
  const buf = await wb.xlsx.writeBuffer();
  return new Response(buf as ArrayBuffer, {
    headers: {
      "Content-Type": "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
      "Content-Disposition": `attachment; filename="${report.filename}.xlsx"`,
      "Cache-Control": "no-store",
    },
  });
}
