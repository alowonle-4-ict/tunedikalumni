import Link from "next/link";
import { and, count, eq, gte, lte, lt, sql, sum } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { periodSummary, reportRange } from "@/lib/reports";
import { getSetting } from "@/lib/settings";
import { naira, todayLagos } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { ConfirmButtonForm } from "@/components/ActionForm";
import { runCleanupAction } from "../../actions";

export const metadata = { title: "Reports & Exports" };

export default async function AdminReports({ searchParams }: { searchParams: Promise<{ from?: string; to?: string }> }) {
  await requireRole("admin");
  const { from, to, start, end } = reportRange(await searchParams);
  const db = await getDb();
  const U = schema.users;
  const M = schema.memberships;
  const today = todayLagos();
  const in30 = new Date(Date.now() + 30 * 86400_000).toLocaleDateString("en-CA", { timeZone: "Africa/Lagos" });
  const [s, [{ n: totalMembers }], [{ n: activeMembers }], [{ n: expiring30 }], [{ s: donations }], [{ n: stale }], lastRun] = await Promise.all([
    periodSummary(start, end),
    db.select({ n: count() }).from(U).where(eq(U.role, "member")),
    db.select({ n: count() }).from(M).where(eq(M.status, "active")),
    db.select({ n: count() }).from(M).where(and(eq(M.status, "active"), gte(M.membershipExpiryDate, today), lte(M.membershipExpiryDate, in30))),
    db.select({ s: sum(schema.donationPayments.amount) }).from(schema.donationPayments).where(eq(schema.donationPayments.status, "success")),
    db
      .select({ n: count() })
      .from(U)
      .where(and(eq(U.role, "member"), lt(U.createdAt, new Date(Date.now() - 7 * 86400_000)), sql`NOT EXISTS (SELECT 1 FROM payments p WHERE p.user_id = ${U.id} AND p.status = 'success')`)),
    getSetting("_cleanup_last_run", "0"),
  ]);
  const q = `from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`;
  const last = Number(lastRun) ? new Date(Number(lastRun) * 1000).toLocaleString("en-GB", { timeZone: "Africa/Lagos", day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }) : "Never";
  const cards: [string, string, string, string][] = [
    ["Revenue (period)", naira(s.revenue), "success", "green bi-currency-exchange"],
    ["Total Members", totalMembers.toLocaleString(), "", "blue bi-people-fill"],
    ["Active Members", activeMembers.toLocaleString(), "success", "green bi-award-fill"],
    ["Expiring ≤ 30 days", expiring30.toLocaleString(), "accent", "orange bi-hourglass-split"],
    ["Online (period)", naira(s.online), "", "blue bi-credit-card"],
    ["Offline (period)", naira(s.offline), "accent", "orange bi-bank"],
    ["Pending / Rejected", `${s.pending} / ${s.rejected}`, "danger", "red bi-exclamation-circle"],
    ["Total Donations", naira(donations ?? 0), "danger", "red bi-heart-fill"],
  ];
  const exports: { title: string; icon: string; desc: string; links: [string, string][] }[] = [
    { title: "Payments Report", icon: "bi-cash-stack text-success", desc: `Every payment from ${from} to ${to}, with a summary.`, links: [["All", `type=payments&${q}`], ["Successful", `type=payments&${q}&status=success`], ["Pending", `type=payments&${q}&status=pending`]] },
    { title: "Members Report", icon: "bi-people-fill text-primary", desc: "All members with membership status and totals paid.", links: [["All", "type=members"], ["Active", "type=members&mem_status=active"], ["Expired", "type=members&mem_status=expired"]] },
    { title: "Donations Report", icon: "bi-heart-fill text-danger", desc: `Campaign totals and donations from ${from} to ${to}.`, links: [["Download", `type=donations&${q}`]] },
    { title: "Expiring Memberships", icon: "bi-hourglass-split text-warning", desc: "Active members whose membership ends soon.", links: [["30 days", "type=expiring&days=30"], ["60 days", "type=expiring&days=60"], ["90 days", "type=expiring&days=90"]] },
  ];
  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 className="fw-bold mb-0"><i className="bi bi-file-earmark-bar-graph me-2" />Reports &amp; Exports</h4>
      </div>
      <Flash />
      <div className="card mb-4">
        <div className="card-body">
          <form method="get" className="row g-2 align-items-end">
            <div className="col-sm-4 col-md-3">
              <label className="form-label small fw-semibold">From Date</label>
              <input type="date" name="from" className="form-control form-control-sm" defaultValue={from} />
            </div>
            <div className="col-sm-4 col-md-3">
              <label className="form-label small fw-semibold">To Date</label>
              <input type="date" name="to" className="form-control form-control-sm" defaultValue={to} />
            </div>
            <div className="col-auto">
              <button type="submit" className="btn btn-primary btn-sm">Apply</button>{" "}
              <Link href="/admin/reports" className="btn btn-outline-secondary btn-sm">Reset</Link>
            </div>
          </form>
        </div>
      </div>
      <div className="row g-3 mb-4">
        {cards.map(([label, value, cls, icon]) => {
          const [color, bi] = icon.split(" ");
          return (
            <div className="col-sm-6 col-lg-3" key={label}>
              <div className={`stat-card ${cls}`}>
                <div className={`stat-icon ${color}`}><i className={`bi ${bi}`} /></div>
                <div><div className="stat-label">{label}</div><div className="fw-bold">{value}</div></div>
              </div>
            </div>
          );
        })}
      </div>
      <div className="row g-4 mb-4">
        {exports.map((e) => (
          <div className="col-md-6" key={e.title}>
            <div className="card h-100">
              <div className="card-body">
                <h6 className="fw-bold"><i className={`bi ${e.icon} me-2`} />{e.title}</h6>
                <p className="text-muted small">{e.desc}</p>
                <div className="d-flex gap-2 flex-wrap">
                  {e.links.map(([label, qs]) => (
                    <a key={label} href={`/admin/export?${qs}`} className="btn btn-outline-success btn-sm"><i className="bi bi-file-earmark-excel me-1" />{label}</a>
                  ))}
                </div>
              </div>
            </div>
          </div>
        ))}
      </div>
      <div className="card mb-4">
        <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0"><i className="bi bi-ballot-fill me-2 text-primary" />Election Reports</h6></div>
        <div className="card-body">
          <p className="text-muted small">Every position with its candidates, votes, share and winner.</p>
          <a href="/admin/export?type=elections" className="btn btn-outline-success btn-sm"><i className="bi bi-file-earmark-excel me-1" />Election Results (Excel)</a>
        </div>
      </div>
      <div className="card border-warning">
        <div className="card-header bg-white py-3"><h6 className="fw-bold mb-0"><i className="bi bi-trash3 me-2 text-warning" />Stale Pending Accounts</h6></div>
        <div className="card-body">
          <p className="small mb-2">
            Member accounts older than 7 days with no successful payment: <strong>{stale}</strong>. Last cleanup: <strong>{last}</strong>.
          </p>
          <ConfirmButtonForm action={runCleanupAction} confirm={`Permanently delete ${stale} member account(s) that registered over 7 days ago and never paid?`} className="btn btn-warning btn-sm">
            <i className="bi bi-trash me-1" />Run Cleanup Now
          </ConfirmButtonForm>
        </div>
      </div>
    </>
  );
}
