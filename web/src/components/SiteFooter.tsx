import Link from "next/link";
import { getSettings } from "@/lib/settings";

export async function SiteFooter() {
  const s = await getSettings();
  const siteName = s.site_name || "TUNEDIK Alumni";
  const socials = [
    { url: s.facebook_url, icon: "bi-facebook", title: "Facebook" },
    { url: s.twitter_url, icon: "bi-twitter-x", title: "Twitter / X" },
    { url: s.instagram_url, icon: "bi-instagram", title: "Instagram" },
    { url: s.linkedin_url, icon: "bi-linkedin", title: "LinkedIn" },
  ].filter((x) => x.url);
  const wa = s.whatsapp_number;

  return (
    <>
      <footer className="footer-custom mt-auto">
        <div className="container pb-4">
          <div className="row g-5">
            <div className="col-lg-4">
              <div className="d-flex align-items-center gap-2 mb-3">
                <i className="bi bi-mortarboard-fill fs-4" style={{ color: "var(--accent)" }} />
                <span style={{ color: "var(--footer-heading)", fontSize: "1.1rem", fontWeight: 800, letterSpacing: ".01em" }}>
                  {siteName}
                </span>
              </div>
              <p>
                Connecting alumni across Nigeria and beyond. Stay engaged, renew your membership, and grow your professional
                network.
              </p>
              {socials.length > 0 && (
                <div className="social-icons mt-3">
                  {socials.map((x) => (
                    <a key={x.icon} href={x.url} target="_blank" rel="noopener" title={x.title}>
                      <i className={`bi ${x.icon}`} />
                    </a>
                  ))}
                </div>
              )}
            </div>

            <div className="col-sm-6 col-lg-4">
              <h6>Quick Links</h6>
              <ul className="list-unstyled mb-0">
                <li><Link href="/">Home</Link></li>
                <li><Link href="/register">Register</Link></li>
                <li><Link href="/login">Member Login</Link></li>
                <li><Link href="/dashboard">My Dashboard</Link></li>
                <li><Link href="/payment">Pay Membership</Link></li>
              </ul>
            </div>

            <div className="col-sm-6 col-lg-4">
              <h6>Contact Us</h6>
              <ul className="list-unstyled mb-0">
                {s.site_email && (
                  <li><i className="bi bi-envelope-fill" /> <span>{s.site_email}</span></li>
                )}
                {s.site_phone && (
                  <li><i className="bi bi-telephone-fill" /> <span>{s.site_phone}</span></li>
                )}
                {s.site_address && (
                  <li><i className="bi bi-geo-alt-fill" /> <span>{s.site_address}</span></li>
                )}
                {wa && (
                  <li><i className="bi bi-whatsapp" style={{ color: "#25D366" }} /> <span>{wa}</span></li>
                )}
              </ul>
            </div>
          </div>
        </div>

        <hr />
        <div className="footer-bottom">
          <div className="container">
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
              <small>&copy; {new Date().getFullYear()} {siteName}. All rights reserved.</small>
              <small>
                Developed by{" "}
                {s.developer_url ? (
                  <a href={s.developer_url} target="_blank" rel="noopener" style={{ color: "var(--footer-link-hover)", textDecoration: "none" }}>
                    TUNEDIK IT TEAM
                  </a>
                ) : (
                  "TUNEDIK IT TEAM"
                )}
              </small>
            </div>
          </div>
        </div>
      </footer>

      {wa && (
        <a
          href={`https://wa.me/${wa.replace(/\D/g, "")}?text=Hello%2C%20I%20need%20assistance%20with%20my%20TUNEDIK%20Alumni%20membership.`}
          className="wa-float"
          target="_blank"
          rel="noopener"
          title="Chat on WhatsApp"
        >
          <i className="bi bi-whatsapp" />
          <span className="wa-tooltip">Chat on WhatsApp</span>
        </a>
      )}
    </>
  );
}
