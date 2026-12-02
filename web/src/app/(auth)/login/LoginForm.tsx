"use client";
import Link from "next/link";
import { useActionState } from "react";
import { loginAction, type FormState } from "../actions";
import { ErrorList, PasswordInput, SubmitButton } from "@/components/forms";

export function LoginForm() {
  const [state, action] = useActionState<FormState, FormData>(loginAction, {});
  return (
    <>
      {state.emailNotVerified && (
        <div className="alert alert-warning">
          <strong>Email not verified.</strong> Please check your inbox for the verification link.
          <br />
          <a href="/verify-email?resend=1" className="alert-link small">Resend verification email</a>
        </div>
      )}
      <ErrorList errors={state.errors} />
      <form action={action} noValidate>
        <div className="mb-3">
          <label className="form-label">Email or Phone Number</label>
          <input type="text" name="email" className="form-control" defaultValue={state.values?.email} autoFocus required />
        </div>
        <div className="mb-4">
          <label className="form-label">Password</label>
          <PasswordInput name="password" />
        </div>
        <SubmitButton icon="bi-box-arrow-in-right">Login</SubmitButton>
        <p className="text-center text-muted small mt-3 mb-0">
          <Link href="/forgot-password" className="text-muted">Forgot password?</Link>
        </p>
      </form>
      <hr className="my-3" />
      <p className="text-center text-muted small mb-0">
        Don&apos;t have an account? <Link href="/register" className="fw-semibold">Register here</Link>
      </p>
    </>
  );
}
