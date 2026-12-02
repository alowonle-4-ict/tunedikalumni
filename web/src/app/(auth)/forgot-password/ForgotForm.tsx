"use client";
import Link from "next/link";
import { useActionState } from "react";
import { forgotPasswordAction, type FormState } from "../actions";
import { ErrorList, SubmitButton } from "@/components/forms";

export function ForgotForm() {
  const [state, action] = useActionState<FormState, FormData>(forgotPasswordAction, {});
  if (state.success) {
    return (
      <>
        <div className="alert alert-success">{state.success}</div>
        <p className="text-center small mt-3">
          <Link href="/login" className="fw-semibold">Back to Login</Link>
        </p>
      </>
    );
  }
  return (
    <>
      <ErrorList errors={state.errors} />
      <form action={action} noValidate>
        <div className="mb-3">
          <label className="form-label">Email Address</label>
          <input type="email" name="email" className="form-control" autoFocus required defaultValue={state.values?.email} />
        </div>
        <SubmitButton icon="bi-envelope">Send Reset Link</SubmitButton>
      </form>
      <p className="text-center text-muted small mt-4 mb-0">
        Remembered it? <Link href="/login" className="fw-semibold">Log in</Link>
      </p>
    </>
  );
}
