"use client";
import { useActionState } from "react";
import { firstLoginSetupAction, type FormState } from "../actions";
import { CountryStateFields, ErrorList, PasswordInput, SubmitButton } from "@/components/forms";

export function SetupForm({
  user,
  defaults,
  countries,
  statesByCountry,
  years,
}: {
  user: { firstName: string; lastName: string; phone: string };
  defaults: Record<string, string>;
  countries: string[];
  statesByCountry: Record<string, string[]>;
  years: number[];
}) {
  const [state, action] = useActionState<FormState, FormData>(firstLoginSetupAction, {});
  const v: Record<string, string> = { ...defaults, ...(state.values ?? {}) };
  const known = countries.includes(v.country);
  return (
    <>
      <ErrorList errors={state.errors} />
      <form action={action} noValidate key={JSON.stringify(state.values ?? {})}>
        <div className="row g-3">
          <div className="col-sm-6">
            <label className="form-label">First Name</label>
            <input type="text" className="form-control bg-light" value={user.firstName} disabled />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Last Name</label>
            <input type="text" className="form-control bg-light" value={user.lastName} disabled />
          </div>
          <div className="col-sm-6">
            <label className="form-label">Phone Number</label>
            <input type="text" className="form-control bg-light" value={user.phone} disabled />
          </div>
          <div className="col-sm-6">
            <label className="form-label">
              Email Address <span className="text-danger">*</span>
            </label>
            <input type="email" name="email" className="form-control" defaultValue={v.email} required />
          </div>
          <CountryStateFields
            countries={countries}
            statesByCountry={statesByCountry}
            defaultCountry={v.country_select || (known ? v.country : "Other")}
            defaultCustom={v.country_custom || (known ? "" : v.country)}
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
            <label className="form-label">
              New Password <span className="text-danger">*</span>
            </label>
            <PasswordInput name="password" minLength={8} placeholder="Min. 8 characters" />
          </div>
          <div className="col-sm-6">
            <label className="form-label">
              Confirm Password <span className="text-danger">*</span>
            </label>
            <PasswordInput name="password_confirm" placeholder="Repeat password" />
          </div>
          <div className="col-12">
            <SubmitButton icon="bi-check-circle">Save &amp; Continue</SubmitButton>
          </div>
        </div>
      </form>
      <p className="text-center text-muted small mt-3 mb-0">
        <a href="/logout">Sign out</a>
      </p>
    </>
  );
}
