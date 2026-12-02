"use client";
import { useActionState } from "react";
import { resetPasswordAction, type FormState } from "../actions";
import { ErrorList, PasswordInput, SubmitButton } from "@/components/forms";

export function ResetForm({ token }: { token: string }) {
  const [state, action] = useActionState<FormState, FormData>(resetPasswordAction, {});
  return (
    <>
      <ErrorList errors={state.errors} />
      <form action={action} noValidate>
        <input type="hidden" name="token" value={token} />
        <div className="mb-3">
          <label className="form-label">New Password</label>
          <PasswordInput name="password" minLength={8} placeholder="Min. 8 characters" />
        </div>
        <div className="mb-4">
          <label className="form-label">Confirm New Password</label>
          <input type="password" name="password_confirm" className="form-control" required placeholder="Repeat password" />
        </div>
        <SubmitButton icon="bi-check-circle">Update Password</SubmitButton>
      </form>
    </>
  );
}
