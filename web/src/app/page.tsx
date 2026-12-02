import Link from "next/link";
import { getCurrentUser } from "@/lib/auth";
import { getSetting } from "@/lib/settings";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Home" };

// Phase 1: hero only. Birthdays, stats, campaigns and the welcome popup arrive in phase 2/4.
export default async function HomePage() {
  const [siteName, user] = await Promise.all([getSetting("site_name", "TUNEDIK Alumni"), getCurrentUser()]);
  return (
    <>
      <div className="container pt-3">
        <Flash />
      </div>
      <section className="hero-section">
        <div className="container text-center">
          <div className="mb-4">
            <i className="bi bi-mortarboard-fill" style={{ fontSize: "4rem", color: "var(--accent)" }} />
          </div>
          <h1 className="display-5 fw-bold mb-3">{siteName}</h1>
          <p className="lead mb-4 opacity-75">
            Connecting alumni across Nigeria and beyond. Join your community, renew your membership, and stay engaged with
            fellow graduates.
          </p>
          {!user ? (
            <div className="d-flex flex-wrap gap-3 justify-content-center mt-2">
              <Link href="/register" className="btn btn-warning btn-lg fw-bold px-5">
                <i className="bi bi-person-plus me-2" />
                Join Now
              </Link>
              <Link href="/login" className="btn btn-outline-light btn-lg px-5">
                <i className="bi bi-box-arrow-in-right me-2" />
                Member Login
              </Link>
            </div>
          ) : (
            <Link href="/dashboard" className="btn btn-warning btn-lg fw-bold px-5">
              <i className="bi bi-speedometer2 me-2" />
              Go to Dashboard
            </Link>
          )}
        </div>
      </section>
    </>
  );
}
