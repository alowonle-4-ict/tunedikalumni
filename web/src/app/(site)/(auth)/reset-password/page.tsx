import { redirect } from "next/navigation";
import { getCurrentUser } from "@/lib/auth";
import { findResetToken } from "@/lib/tokens";
import { ResetForm } from "./ResetForm";

export const metadata = { title: "Reset Password" };

export default async function ResetPasswordPage({ searchParams }: { searchParams: Promise<{ token?: string }> }) {
  if (await getCurrentUser()) redirect("/dashboard");
  const token = ((await searchParams).token ?? "").trim();
  const row = await findResetToken(token);
  if (!row) redirect("/forgot-password?expired=1");
  return (
    <div className="auth-wrapper">
      <div className="auth-card">
        <div className="auth-logo text-center w-100">
          <i className="bi bi-shield-lock-fill d-block" style={{ fontSize: "2.5rem", color: "var(--primary)" }} />
          <h3 className="fw-bold mt-2">Set New Password</h3>
          <p className="text-muted small">Hello, {row.firstName}. Choose a strong password.</p>
        </div>
        <ResetForm token={token} />
      </div>
    </div>
  );
}
