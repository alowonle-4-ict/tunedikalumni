"use client";
import { useState } from "react";
import { useFormStatus } from "react-dom";

export function SubmitButton({ icon, children, className = "btn btn-primary w-100 py-2 fw-semibold" }: { icon: string; children: React.ReactNode; className?: string }) {
  const { pending } = useFormStatus();
  return (
    <button type="submit" className={className} disabled={pending}>
      {pending ? <span className="spinner-border spinner-border-sm me-2" /> : <i className={`bi ${icon} me-2`} />}
      {children}
    </button>
  );
}

export function PasswordInput({ name, placeholder, minLength, autoFocus }: { name: string; placeholder?: string; minLength?: number; autoFocus?: boolean }) {
  const [show, setShow] = useState(false);
  return (
    <div className="input-group">
      <input
        type={show ? "text" : "password"}
        name={name}
        className="form-control"
        placeholder={placeholder}
        minLength={minLength}
        autoFocus={autoFocus}
        required
      />
      <button type="button" className="btn btn-outline-secondary" onClick={() => setShow((s) => !s)} aria-label="Show password">
        <i className={`bi ${show ? "bi-eye-slash" : "bi-eye"}`} />
      </button>
    </div>
  );
}

export function ErrorList({ errors }: { errors?: string[] }) {
  if (!errors?.length) return null;
  if (errors.length === 1) return <div className="alert alert-danger">{errors[0]}</div>;
  return (
    <div className="alert alert-danger">
      <ul className="mb-0 ps-3">
        {errors.map((e) => (
          <li key={e}>{e}</li>
        ))}
      </ul>
    </div>
  );
}

/** Country dropdown + state/province select (or free text when the country has no list), as on the PHP site. */
export function CountryStateFields({
  countries,
  statesByCountry,
  defaultCountry = "Nigeria",
  defaultCustom = "",
  defaultState = "",
}: {
  countries: string[];
  statesByCountry: Record<string, string[]>;
  defaultCountry?: string;
  defaultCustom?: string;
  defaultState?: string;
}) {
  const [country, setCountry] = useState(defaultCountry);
  const states = country === "Other" ? [] : (statesByCountry[country] ?? []);
  const isNigeria = country === "Nigeria";
  return (
    <>
      <div className="col-sm-6">
        <label className="form-label">
          Country <span className="text-danger">*</span>
        </label>
        <select name="country" className="form-select" value={country} onChange={(e) => setCountry(e.target.value)} required>
          {countries.map((c) => (
            <option key={c} value={c}>
              {c === "Other" ? "Other (not listed)" : c}
            </option>
          ))}
        </select>
        {country === "Other" && (
          <>
            <input type="text" name="country_custom" className="form-control mt-2" placeholder="Type your country name" defaultValue={defaultCustom} />
            <div className="form-text">First 3 letters will be used in your membership ID (e.g. &quot;France&quot; → FRA).</div>
          </>
        )}
      </div>
      <div className="col-sm-6">
        <label className="form-label">
          State / Province / Region {isNigeria && <span className="text-danger">*</span>}
        </label>
        {states.length > 0 ? (
          <select key={country} name="state" className="form-select" defaultValue={states.includes(defaultState) ? defaultState : ""} required={isNigeria}>
            <option value="">— Select State / Province —</option>
            {states.map((s) => (
              <option key={s} value={s}>
                {s}
              </option>
            ))}
          </select>
        ) : (
          <input key={country} type="text" name="state" className="form-control" placeholder="Enter your state / province / region" defaultValue={defaultState} />
        )}
      </div>
    </>
  );
}
