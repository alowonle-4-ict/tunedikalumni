import { redirect } from "next/navigation";
import Script from "next/script";
import { getCurrentUser } from "@/lib/auth";
import { getSecret, getSetting } from "@/lib/settings";
import { countriesList, graduationYears, worldCountriesAndStates } from "@/lib/countries";
import { RegisterForm } from "./RegisterForm";

export const metadata = { title: "Register" };

export default async function RegisterPage() {
  if (await getCurrentUser()) redirect("/dashboard");
  const [siteName, siteKey, secret] = await Promise.all([
    getSetting("site_name", "TUNEDIK Alumni"),
    getSecret("recaptcha_site_key"),
    getSecret("recaptcha_secret_key"),
  ]);
  const recaptchaKey = siteKey && secret ? siteKey : "";
  const statesByCountry = Object.fromEntries(
    Object.entries(worldCountriesAndStates).map(([c, m]) => [c, Object.keys(m)]),
  );
  return (
    <div className="auth-wrapper py-5" style={{ background: "var(--gray-100)", minHeight: "auto" }}>
      <div className="container">
        <div className="row justify-content-center">
          <div className="col-lg-7">
            <div className="card p-4 p-md-5 shadow">
              <div className="text-center mb-4">
                <i className="bi bi-mortarboard-fill" style={{ fontSize: "2.5rem", color: "var(--primary)" }} />
                <h3 className="fw-bold mt-2">Create Account</h3>
                <p className="text-muted small">Register to join {siteName}</p>
              </div>
              <RegisterForm
                countries={countriesList()}
                statesByCountry={statesByCountry}
                years={graduationYears()}
                recaptchaKey={recaptchaKey}
              />
            </div>
          </div>
        </div>
      </div>
      {recaptchaKey && <Script src="https://www.google.com/recaptcha/api.js" strategy="afterInteractive" />}
    </div>
  );
}
