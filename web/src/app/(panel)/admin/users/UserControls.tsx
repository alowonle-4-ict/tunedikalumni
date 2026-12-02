"use client";
import { useEffect, useState } from "react";

type Action = (fd: FormData) => Promise<void>;
const BULK_FORM = "bulkUsersForm";

/** Row checkboxes belong to the bulk form via the `form` attribute (forms can't be nested in rows). */
export function RowCheckbox({ id }: { id: number }) {
  return <input type="checkbox" className="form-check-input row-check" name="selected_ids" value={id} form={BULK_FORM} onChange={() => window.dispatchEvent(new Event("rowcheck"))} />;
}

export function SelectAll() {
  return (
    <input
      type="checkbox"
      className="form-check-input"
      aria-label="Select all"
      onChange={(e) => {
        document.querySelectorAll<HTMLInputElement>(".row-check").forEach((c) => (c.checked = e.target.checked));
        window.dispatchEvent(new Event("rowcheck"));
      }}
    />
  );
}

export function BulkBar({ action, back, periods }: { action: Action; back: string; periods: { value: string; label: string }[] }) {
  const [n, setN] = useState(0);
  const [bulk, setBulk] = useState("");
  const [ptype, setPtype] = useState("dues");
  useEffect(() => {
    const update = () => setN(document.querySelectorAll<HTMLInputElement>(".row-check:checked").length);
    window.addEventListener("rowcheck", update);
    return () => window.removeEventListener("rowcheck", update);
  }, []);
  const confirmText =
    bulk === "delete"
      ? `Permanently delete ${n} user(s) and all their data? This cannot be undone.`
      : bulk === "mark_paid"
        ? `Record a payment and activate membership for ${n} user(s)?`
        : `Apply "${bulk}" to ${n} user(s)?`;
  return (
    <div className={`alert alert-primary align-items-center gap-3 flex-wrap mb-3 ${n ? "d-flex" : "d-none"}`}>
      <span className="fw-semibold small">{n} selected</span>
      <form id={BULK_FORM} action={action} className="d-flex align-items-center gap-2 flex-wrap" onSubmit={(e) => { if (!bulk || !confirm(confirmText)) e.preventDefault(); }}>
        <input type="hidden" name="back" value={back} />
        <select name="bulk_action" className="form-select form-select-sm" style={{ width: "auto" }} value={bulk} onChange={(e) => setBulk(e.target.value)}>
          <option value="">— Choose action —</option>
          <option value="activate">Activate</option>
          <option value="deactivate">Deactivate</option>
          <option value="mark_paid">Mark as Paid</option>
          <option value="delete">Delete</option>
        </select>
        {bulk === "mark_paid" && (
          <>
            <select name="bulk_payment_type" className="form-select form-select-sm" style={{ width: "auto" }} value={ptype} onChange={(e) => setPtype(e.target.value)}>
              <option value="registration">Registration Fee</option>
              <option value="dues">Membership Dues</option>
            </select>
            {ptype === "dues" && (
              <select name="bulk_dues_period" className="form-select form-select-sm" style={{ width: "auto" }} defaultValue="annually">
                {periods.map((p) => (
                  <option key={p.value} value={p.value}>{p.label}</option>
                ))}
              </select>
            )}
          </>
        )}
        <button type="submit" className={`btn btn-sm ${bulk === "delete" ? "btn-danger" : "btn-primary"}`}>Apply</button>
      </form>
    </div>
  );
}

type RowUser = { id: number; name: string; role: string; isActive: boolean; suspended: boolean; twoFa: boolean };

/** Per-user actions: role, suspend/unsuspend, enable/disable, 2FA reset, password reset, delete. */
export function UserActions({ action, back, user }: { action: Action; back: string; user: RowUser }) {
  const [panel, setPanel] = useState<"" | "suspend" | "password" | "delete">("");
  const hidden = (a: string) => (
    <>
      <input type="hidden" name="action" value={a} />
      <input type="hidden" name="user_id" value={user.id} />
      <input type="hidden" name="back" value={back} />
    </>
  );
  const ask = (msg: string) => (e: React.FormEvent) => { if (!confirm(msg)) e.preventDefault(); };
  return (
    <div style={{ minWidth: 190 }}>
      <div className="d-flex flex-wrap gap-1">
        <form action={action}>
          {hidden("set_role")}
          <select
            name="role"
            defaultValue={user.role}
            className="form-select form-select-sm"
            style={{ width: "auto", fontSize: ".75rem" }}
            onChange={(e) => {
              const form = e.currentTarget.form!;
              if (confirm(`Change ${user.name}'s role to ${e.currentTarget.selectedOptions[0].text}?`)) form.requestSubmit();
              else e.currentTarget.value = user.role;
            }}
          >
            <option value="member">Member</option>
            <option value="financial_secretary">Fin. Sec.</option>
            <option value="nec_member">NEC Member</option>
            <option value="admin">Admin</option>
          </select>
        </form>
        {user.suspended ? (
          <form action={action} onSubmit={ask(`Unsuspend ${user.name}?`)}>
            {hidden("unsuspend")}
            <button className="btn btn-sm btn-outline-success" title="Unsuspend"><i className="bi bi-unlock" /></button>
          </form>
        ) : (
          <button type="button" className="btn btn-sm btn-outline-danger" title="Suspend" onClick={() => setPanel(panel === "suspend" ? "" : "suspend")}><i className="bi bi-slash-circle" /></button>
        )}
        <form action={action} onSubmit={ask(`${user.isActive ? "Disable" : "Enable"} ${user.name}'s account?`)}>
          {hidden("toggle_active")}
          <button className={`btn btn-sm ${user.isActive ? "btn-outline-secondary" : "btn-outline-success"}`} title={user.isActive ? "Disable" : "Enable"}>
            <i className={`bi ${user.isActive ? "bi-toggle-on" : "bi-toggle-off"}`} />
          </button>
        </form>
        {user.twoFa && (
          <form action={action} onSubmit={ask(`Turn off two-factor authentication for ${user.name}?`)}>
            {hidden("disable_2fa")}
            <button className="btn btn-sm btn-outline-info" title="Disable 2FA"><i className="bi bi-shield-x" /></button>
          </form>
        )}
        <button type="button" className="btn btn-sm btn-outline-warning" title="Reset password" onClick={() => setPanel(panel === "password" ? "" : "password")}><i className="bi bi-key" /></button>
        <button type="button" className="btn btn-sm btn-outline-danger" title="Delete" onClick={() => setPanel(panel === "delete" ? "" : "delete")}><i className="bi bi-trash" /></button>
      </div>

      {panel === "suspend" && (
        <form action={action} className="mt-2 p-2 border rounded bg-light">
          {hidden("suspend")}
          <textarea name="suspension_reason" className="form-control form-control-sm mb-2" rows={2} required placeholder="Reason for suspension (required)" />
          <button className="btn btn-sm btn-danger">Suspend</button>{" "}
          <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setPanel("")}>Cancel</button>
        </form>
      )}
      {panel === "password" && (
        <form action={action} className="mt-2 p-2 border rounded bg-light">
          {hidden("reset_password")}
          <input type="text" name="new_password" className="form-control form-control-sm mb-2" minLength={8} required placeholder="New password (min. 8)" autoComplete="new-password" />
          <button className="btn btn-sm btn-warning">Reset Password</button>{" "}
          <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setPanel("")}>Cancel</button>
        </form>
      )}
      {panel === "delete" && (
        <form action={action} className="mt-2 p-2 border border-danger rounded bg-light" onSubmit={ask(`Permanently delete ${user.name} and all their data? This cannot be undone.`)}>
          {hidden("delete_user")}
          <div className="small text-danger mb-2"><strong>Permanent.</strong> Deletes {user.name}, their payments, membership and all related records.</div>
          <button className="btn btn-sm btn-danger">Delete permanently</button>{" "}
          <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setPanel("")}>Cancel</button>
        </form>
      )}
    </div>
  );
}
