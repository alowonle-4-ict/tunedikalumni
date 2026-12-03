import Link from "next/link";
import { redirect } from "next/navigation";
import { and, asc, eq, ne } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { activeLoanOf, busyGuarantorIds } from "@/lib/loans";
import { getMembership } from "@/lib/membership";
import { ApplyForm } from "../LoanForms";

export const metadata = { title: "Apply for Loan" };

export default async function LoanApplyPage() {
  const user = await requireUser();
  // These checks only redirect; the action re-checks everything on submit.
  if ((await getMembership(user.id))?.status !== "active") redirect("/my-loans");
  if (user.isDemo || (await activeLoanOf(user.id))) redirect("/my-loans");
  const busy = await busyGuarantorIds();
  if (busy.has(user.id)) redirect("/my-loans");

  const db = await getDb();
  const U = schema.users;
  const M = schema.memberships;
  const members = await db
    .select({ id: U.id, f: U.firstName, l: U.lastName, mid: M.membershipId })
    .from(U)
    .innerJoin(M, eq(M.userId, U.id))
    .where(and(eq(M.status, "active"), ne(U.id, user.id)))
    .orderBy(asc(U.firstName), asc(U.lastName));

  return (
    <div style={{ maxWidth: 720 }}>
      <div className="d-flex align-items-center gap-3 mb-4">
        <Link href="/my-loans" className="btn btn-sm btn-outline-secondary"><i className="bi bi-arrow-left" /></Link>
        <div>
          <h4 className="fw-bold mb-0"><i className="bi bi-bank me-2 text-primary" />Apply for a Loan</h4>
          <p className="text-muted small mb-0">Fill in the details below and select two active member guarantors.</p>
        </div>
      </div>
      <ApplyForm members={members.map((m) => ({ id: m.id, name: `${m.f} ${m.l}`, membershipId: m.mid, busy: busy.has(m.id) }))} />
    </div>
  );
}
