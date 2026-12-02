import { redirect } from "next/navigation";
import { getCurrentUser } from "@/lib/auth";
import { Flash } from "@/components/Flash";
import { ForgotForm } from "./ForgotForm";

export const metadata = { title: "Forgot Password" };

export default async function ForgotPasswordPage({ searchParams }: { searchParams: Promise<{ expired?: string }> }) {
  if (await getCurrentUser()) redirect("/dashboard");
  return (
    <div className="auth-wrapper">
      <div className="auth-card">
        <div className="auth-logo text-center w-100">
          <i className="bi bi-key-fill d-block" style={{ fontSize: "2.5rem", color: "var(--primary)" }} />
          <h3 className="fw-bold mt-2">Forgot Password</h3>
          <p className="text-muted small">Enter your email and we&apos;ll send a reset link</p>
        </div>
        <Flash />
        {(await searchParams).expired && (
          <div className="alert alert-danger">This password reset link is invalid or has expired. Please request a new one.</div>
        )}
        <ForgotForm />
      </div>
    </div>
  );
}
