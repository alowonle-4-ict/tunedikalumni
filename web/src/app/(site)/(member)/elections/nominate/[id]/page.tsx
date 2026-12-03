import Link from "next/link";
import { redirect } from "next/navigation";
import { and, asc, eq, ne } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { electionState, getPosition } from "@/lib/elections";
import { getSetting } from "@/lib/settings";
import { Flash } from "@/components/Flash";
import { SubmitButton } from "@/components/forms";
import { nominateMember } from "../../../election-actions";

export const metadata = { title: "Nominate a Member" };

export default async function NominatePage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  const posId = Number((await params).id) || 0;
  if ((await getSetting("allow_member_nominations", "0")) !== "1") redirect("/elections");
  const pos = await getPosition(posId);
  if (!pos || electionState(pos) !== "applications_open") redirect("/elections");
  const db = await getDb();
  const U = schema.users;
  const N = schema.electionNominations;
  const [members, [mine]] = await Promise.all([
    db
      .select({ id: U.id, f: U.firstName, l: U.lastName, mid: schema.memberships.membershipId })
      .from(U)
      .leftJoin(schema.memberships, and(eq(schema.memberships.userId, U.id), eq(schema.memberships.status, "active")))
      .where(and(eq(U.role, "member"), eq(U.isActive, true), ne(U.id, user.id)))
      .orderBy(asc(U.firstName), asc(U.lastName)),
    db.select().from(N).where(and(eq(N.nominatorId, user.id), eq(N.positionId, posId))).limit(1),
  ]);

  return (
    <div style={{ maxWidth: 720 }}>
      <Link href="/elections" className="text-decoration-none text-muted small"><i className="bi bi-arrow-left me-1" />Back to Elections</Link>
      <h3 className="fw-bold mt-2 mb-1"><i className="bi bi-person-heart me-2 text-primary" />Nominate a Member</h3>
      <p className="text-muted mb-4">Position: <strong>{pos.title}</strong></p>
      <Flash />
      <div className="card shadow-sm">
        <div className="card-body">
          {mine && <div className="alert alert-info small">You have already nominated someone for this position. Submitting again replaces your nomination.</div>}
          <form action={nominateMember}>
            <input type="hidden" name="position_id" value={posId} />
            <div className="mb-3">
              <label className="form-label fw-semibold">Member to nominate</label>
              <select name="nominee_id" className="form-select" required defaultValue={mine?.nomineeId ?? ""}>
                <option value="" disabled>Select a member…</option>
                {members.map((m) => (
                  <option key={m.id} value={m.id}>{m.f} {m.l}{m.mid ? ` (${m.mid})` : ""}</option>
                ))}
              </select>
            </div>
            <div className="mb-3">
              <label className="form-label fw-semibold">Why are you nominating them? <span className="text-muted fw-normal">(optional)</span></label>
              <textarea name="message" className="form-control" rows={3} maxLength={2000} defaultValue={mine?.message ?? ""} />
            </div>
            <SubmitButton icon="bi-send" className="btn btn-primary">Submit Nomination</SubmitButton>
          </form>
        </div>
      </div>
    </div>
  );
}
