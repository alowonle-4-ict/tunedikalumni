"use client";
import { useActionState } from "react";
import { verify2faAction, type FormState } from "../actions";
import { ErrorList, SubmitButton } from "@/components/forms";

export function Verify2faForm() {
  const [state, action] = useActionState<FormState, FormData>(verify2faAction, {});
  return (
    <>
      <ErrorList errors={state.errors} />
      <form action={action} noValidate>
        <div className="mb-4">
          <label className="form-label fw-semibold">Verification Code</label>
          <input
            type="text"
            name="code"
            className="form-control text-center fw-bold"
            style={{ fontSize: "1.5rem", letterSpacing: 6 }}
            maxLength={6}
            pattern="[0-9]{6}"
            inputMode="numeric"
            autoComplete="one-time-code"
            autoFocus
            required
            placeholder="000000"
          />
          <div className="form-text">Open your authenticator app for the current code.</div>
        </div>
        <SubmitButton icon="bi-check-circle" className="btn btn-primary w-100 py-2 fw-semibold mb-3">Verify &amp; Login</SubmitButton>
      </form>
    </>
  );
}
