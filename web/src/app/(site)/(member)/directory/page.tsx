import Link from "next/link";
import { and, asc, count, eq, ilike, or, type SQL } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { graduationYears, worldCountriesAndStates } from "@/lib/countries";
import { avatarUrl } from "@/lib/uploads";

export const metadata = { title: "Member Directory" };

const PER_PAGE = 18;

export default async function DirectoryPage({ searchParams }: { searchParams: Promise<Record<string, string | undefined>> }) {
  const user = await requireUser();
  const sp = await searchParams;
  const q = (sp.q ?? "").trim();
  const state = (sp.state ?? "").trim();
  const year = Number(sp.year ?? 0) || 0;
  const page = Math.max(1, Number(sp.page ?? 1) || 1);

  const { users, memberships } = schema;
  const where: SQL[] = [eq(memberships.status, "active")];
  if (user.isDemo) {
    where.push(eq(users.id, user.id));
  } else {
    if (q) where.push(or(ilike(users.firstName, `%${q}%`), ilike(users.lastName, `%${q}%`), ilike(users.department, `%${q}%`))!);
    if (state) where.push(eq(users.state, state));
    if (year) where.push(eq(users.graduationYear, year));
  }
  const db = await getDb();
  const cond = and(...where);
  const [[{ n: total }], members] = await Promise.all([
    db.select({ n: count() }).from(users).innerJoin(memberships, eq(memberships.userId, users.id)).where(cond),
    db
      .select({
        id: users.id,
        firstName: users.firstName,
        lastName: users.lastName,
        state: users.state,
        department: users.department,
        graduationYear: users.graduationYear,
        profilePicture: users.profilePicture,
        currentJobRole: users.currentJobRole,
        membershipId: memberships.membershipId,
      })
      .from(users)
      .innerJoin(memberships, eq(memberships.userId, users.id))
      .where(cond)
      .orderBy(asc(users.firstName), asc(users.lastName))
      .limit(PER_PAGE)
      .offset((page - 1) * PER_PAGE),
  ]);
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const states = Object.keys(worldCountriesAndStates.Nigeria);
  const qs = (p: number) => new URLSearchParams({ ...(q && { q }), ...(state && { state }), ...(year && { year: String(year) }), page: String(p) }).toString();

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-people-fill me-2" />Member Directory</h2>
        <p className="text-muted small mb-0">{user.isDemo ? "Showing your own profile only" : `${total.toLocaleString()} active members`}</p>
      </div>

      {user.isDemo ? (
        <div className="alert alert-secondary small mb-4">
          <i className="bi bi-lock-fill me-1" />
          The demo account can only view its own directory entry, not other members.
        </div>
      ) : (
        <form method="get" className="card shadow-sm mb-4">
          <div className="card-body">
            <div className="row g-2">
              <div className="col-12 col-md-4">
                <input type="text" name="q" className="form-control" placeholder="Search by name or department..." defaultValue={q} />
              </div>
              <div className="col-12 col-md-3">
                <select name="state" className="form-select" defaultValue={state}>
                  <option value="">All States</option>
                  {states.map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-2">
                <select name="year" className="form-select" defaultValue={year || ""}>
                  <option value="">All Years</option>
                  {graduationYears().map((y) => (
                    <option key={y} value={y}>{y}</option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-2">
                <button type="submit" className="btn btn-primary w-100"><i className="bi bi-search me-1" />Search</button>
              </div>
              {(q || state || year > 0) && (
                <div className="col-12 col-md-1">
                  <Link href="/directory" className="btn btn-outline-secondary w-100" title="Clear filters"><i className="bi bi-x-lg" /></Link>
                </div>
              )}
            </div>
          </div>
        </form>
      )}

      {members.length === 0 ? (
        <div className="text-center py-5 text-muted">
          <i className="bi bi-person-x fs-1" />
          <p className="mt-3">No members found matching your search.</p>
        </div>
      ) : (
        <>
          <div className="row g-3">
            {members.map((m) => (
              <div className="col-12 col-sm-6 col-md-4 col-lg-3" key={m.id}>
                <div className="card shadow-sm h-100 text-center p-3">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={avatarUrl(m)} alt={m.firstName} className="rounded-circle mx-auto mb-2" style={{ width: 64, height: 64, objectFit: "cover", border: "2px solid var(--bs-primary)" }} />
                  <div className="fw-bold small">{m.firstName} {m.lastName}</div>
                  {m.currentJobRole && (
                    <div className="text-primary" style={{ fontSize: ".72rem", fontWeight: 600 }}><i className="bi bi-briefcase me-1" />{m.currentJobRole}</div>
                  )}
                  <div className="text-muted" style={{ fontSize: ".7rem" }}>{m.membershipId}</div>
                  {m.department && <div className="text-muted small mt-1"><i className="bi bi-book me-1" />{m.department}</div>}
                  {m.graduationYear && <div className="text-muted small"><i className="bi bi-mortarboard me-1" />Class of {m.graduationYear}</div>}
                  {m.state && <div className="text-muted small"><i className="bi bi-geo-alt me-1" />{m.state}</div>}
                </div>
              </div>
            ))}
          </div>
          {pages > 1 && (
            <nav className="mt-4">
              <ul className="pagination justify-content-center flex-wrap">
                {Array.from({ length: pages }, (_, i) => i + 1).map((i) => (
                  <li key={i} className={`page-item ${i === page ? "active" : ""}`}>
                    <Link className="page-link" href={`/directory?${qs(i)}`}>{i}</Link>
                  </li>
                ))}
              </ul>
            </nav>
          )}
        </>
      )}
    </>
  );
}
