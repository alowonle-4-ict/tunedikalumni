import { redirect } from "next/navigation";
import { requireUser } from "@/lib/auth";
import { countriesList, graduationYears, worldCountriesAndStates } from "@/lib/countries";
import { SetupForm } from "./SetupForm";

export const metadata = { title: "Complete Your Account" };

export default async function FirstLoginSetupPage() {
  const user = await requireUser({ allowSetup: true });
  if (!user.mustChangePassword) redirect("/dashboard");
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
                <i className="bi bi-shield-lock-fill" style={{ fontSize: "2.5rem", color: "var(--primary)" }} />
                <h3 className="fw-bold mt-2">Complete Your Account</h3>
                <p className="text-muted small">
                  Welcome, {user.firstName}! For security, set your own email address and password before continuing.
                </p>
              </div>
              <SetupForm
                user={{ firstName: user.firstName, lastName: user.lastName, phone: user.phone ?? "" }}
                defaults={{
                  country: user.country || "Nigeria",
                  state: user.state ?? "",
                  department: user.department ?? "",
                  graduation_year: user.graduationYear ? String(user.graduationYear) : "",
                }}
                countries={countriesList()}
                statesByCountry={statesByCountry}
                years={graduationYears()}
              />
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
