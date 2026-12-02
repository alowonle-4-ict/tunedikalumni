import { redirect } from "next/navigation";
import { getCurrentUser, getUserById } from "@/lib/auth";
import { readPending2fa } from "@/lib/session";
import { Flash } from "@/components/Flash";
import { Verify2faForm } from "./Verify2faForm";

export const metadata = { title: "Two-Factor Verification" };

export default async function Verify2faPage() {
  if (await getCurrentUser()) redirect("/dashboard");
  const uid = await readPending2fa();
  if (!uid) redirect("/login");
  const user = await getUserById(uid);
  if (!user || !user.isActive) redirect("/login");
  if (!user.totpSecret) {
    // Cookies can only be written from actions/route handlers, so hand off to the legacy route.
    redirect("/verify-2fa/legacy");
  }
  return (
    <div className="auth-wrapper">
      <div className="auth-card">
        <div className="auth-logo text-center w-100">
          <i className="bi bi-shield-check d-block" style={{ fontSize: "2.5rem", color: "var(--primary)" }} />
          <h3 className="fw-bold mt-2">Verify Your Identity</h3>
          <p className="text-muted small">Enter the 6-digit code from your authenticator app</p>
        </div>
        <Flash />
        <Verify2faForm />
        <p className="text-center text-muted small mt-3 mb-0">
          <a href="/logout">Cancel &amp; return to login</a>
        </p>
      </div>
    </div>
  );
}

