import { redirect } from "next/navigation";
import { getCurrentUser } from "@/lib/auth";
import { getSetting } from "@/lib/settings";
import { Flash } from "@/components/Flash";
import { LoginForm } from "./LoginForm";

export const metadata = { title: "Login" };

export default async function LoginPage({ searchParams }: { searchParams: Promise<{ next?: string }> }) {
  if (await getCurrentUser()) redirect("/dashboard");
  const [siteName, sp] = await Promise.all([getSetting("site_name", "TUNEDIK Alumni"), searchParams]);
  return (
    <div className="auth-wrapper">
      <div className="auth-card">
        <div className="auth-logo text-center w-100">
          <i className="bi bi-mortarboard-fill d-block" />
          <h3 className="fw-bold mt-2">{siteName}</h3>
          <p className="text-muted small">Member Login</p>
        </div>
        <Flash />
        {sp.next === "required" && <div className="alert alert-danger">Please log in to access that page.</div>}
        <LoginForm />
      </div>
    </div>
  );
}
