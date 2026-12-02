"use client";
import Link from "next/link";
import { useActionState } from "react";
import { registerAction, type FormState } from "../actions";
import { CountryStateFields, ErrorList, PasswordInput, SubmitButton } from "@/components/forms";

export function RegisterForm({
  countries,
  statesByCountry,
  years,
  recaptchaKey,
}: {
  countries: string[];
  statesByCountry: Record<string, string[]>;
  years: number[];
  recaptchaKey: string;
}) {
  const [state, action] = useActionState<FormState, FormData>(registerAction, {});
  const v = state.values ?? {};
  return (
    <>
      <ErrorList errors={state.errors} />
      <form action={action} noValidate key={JSON.stringify(v)}>
        {/* Honeypot: hidden from people; bots that fill every field trip it */}
        <div style={{ position: "absolute", left: -9999, top: -9999 }} aria-hidden="true">
          <label htmlFor="website">Leave this field blank</label>
          <input type="text" name="website" id="website" tabIndex={-1} autoComplete="off" />
        </div>
        <div className="row g-3">
          <div className="col-sm-6">
            <label className="form-label">First Name <span className="text-danger">*</span></label>
            <input type="text" name="first_name" className="form-control" defaultValue={v.first_name} required />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Last Name <span className="text-danger">*</span></label>
            <input type="text" name="last_name" className="form-control" defaultValue={v.last_name} required />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Email Address <span className="text-danger">*</span></label>
            <input type="email" name="email" className="form-control" defaultValue={v.email} required />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Phone Number <span className="text-danger">*</span></label>
            <input type="tel" name="phone" className="form-control" defaultValue={v.phone} required />
          </div>
          <CountryStateFields
            countries={countries}
            statesByCountry={statesByCountry}
            defaultCountry={v.country_select || "Nigeria"}
            defaultCustom={v.country_custom}
            defaultState={v.state}
          />
          <div className="col-sm-6">
            <label className="form-label">Department / Faculty</label>
            <input type="text" name="department" className="form-control" defaultValue={v.department} />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Graduation Year</label>
            <select name="graduation_year" className="form-select" defaultValue={v.graduation_year ?? ""}>
              <option value="">— Select Year —</option>
              {years.map((y) => (
                <option key={y} value={y}>
                  {y}
                </option>
              ))}
            </select>
          </div>
          <div className="col-sm-6">
            <label className="form-label">Password <span className="text-danger">*</span></label>
            <PasswordInput name="password" minLength={8} placeholder="Min. 8 characters" />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Confirm Password <span className="text-danger">*</span></label>
            <PasswordInput name="password_confirm" placeholder="Repeat password" />
          </div>
          <div className="col-12">
            <div className="form-check">
              <input className="form-check-input" type="checkbox" name="terms_accepted" id="terms" value="1" required />
              <label className="form-check-label small" htmlFor="terms">
                I agree to the{" "}
                <a href="/terms" target="_blank" className="fw-semibold">
                  Terms &amp; Conditions
                </a>{" "}
                and{" "}
                <a href="/terms#privacy" target="_blank" className="fw-semibold">
                  Privacy Policy
                </a>
                . <span className="text-danger">*</span>
              </label>
            </div>
          </div>
          {recaptchaKey && (
            <div className="col-12">
              <div className="g-recaptcha" data-sitekey={recaptchaKey} />
            </div>
          )}
          <div className="col-12">
            <SubmitButton icon="bi-person-check">Create Account</SubmitButton>
          </div>
        </div>
      </form>
      <p className="text-center text-muted small mt-3 mb-0">
        Already have an account?{" "}
        <Link href="/login" className="fw-semibold">
          Log in
        </Link>
      </p>
    </>
  );
}
