import Link from "next/link";
import { requireRole } from "@/lib/auth";
import { getSettings } from "@/lib/settings";
import { uploadUrl } from "@/lib/uploads";
import { Flash } from "@/components/Flash";
import { ActionForm } from "@/components/ActionForm";
import { SubmitButton } from "@/components/forms";
import { dangerResetAction, saveSettingsAction } from "../../actions";

export const metadata = { title: "System Settings" };

const TABS = [
  ["branding", "Branding", ""],
  ["social", "Social & WhatsApp", ""],
  ["payment", "Payments", ""],
  ["smtp", "Email (SMTP)", ""],
  ["documents", "Documents", "bi-file-earmark-pdf text-danger"],
  ["popup", "Welcome Popup", "bi-window-stack text-warning"],
  ["idcard", "ID Card", "bi-person-badge text-primary"],
  ["member_access", "Member Access", "bi-shield-lock text-success"],
  ["danger", "Danger Zone", "bi-exclamation-triangle-fill"],
] as const;

export default async function SettingsPage({ searchParams }: { searchParams: Promise<{ tab?: string }> }) {
  await requireRole("admin");
  const tab = (await searchParams).tab ?? "branding";
  const active = TABS.some(([k]) => k === tab) ? tab : "branding";
  const s = await getSettings();
  const v = (k: string, d = "") => s[k] ?? d;
  const on = (k: string, d = "0") => (s[k] ?? d) === "1";
  const env = (k: string) => !!process.env[k];

  const Text = ({ name, label, type = "text", help, placeholder }: { name: string; label: string; type?: string; help?: string; placeholder?: string }) => (
    <div className="col-md-6">
      <label className="form-label fw-semibold">{label}</label>
      <input type={type} name={name} className="form-control" defaultValue={v(name)} placeholder={placeholder} />
      {help && <div className="form-text">{help}</div>}
    </div>
  );
  const Secret = ({ name, label, envVar }: { name: string; label: string; envVar: string }) => (
    <div className="col-md-6">
      <label className="form-label fw-semibold">{label}</label>
      <input type="password" name={name} className="form-control" autoComplete="new-password" placeholder={v(name) ? "Saved — leave blank to keep" : "Not set"} />
      <div className="form-text">
        {env(envVar) ? (
          <span className="text-success"><i className="bi bi-check-circle me-1" />Set in Vercel ({envVar}); that value is used instead.</span>
        ) : (
          <>Leave blank to keep the saved value. For best security, set <code>{envVar}</code> in Vercel instead.</>
        )}
      </div>
    </div>
  );
  const Check = ({ name, label, help, def = "0" }: { name: string; label: string; help?: string; def?: string }) => (
    <div className="form-check form-switch mb-3">
      <input className="form-check-input" type="checkbox" name={name} id={name} defaultChecked={on(name, def)} />
      <label className="form-check-label fw-semibold" htmlFor={name}>{label}</label>
      {help && <div className="form-text">{help}</div>}
    </div>
  );
  const Section = ({ id, children, upload }: { id: string; children: React.ReactNode; upload?: boolean }) => (
    <div className="card shadow-sm">
      <div className="card-body">
        <ActionForm action={saveSettingsAction}>
          <input type="hidden" name="section" value={id} />
          {children}
          <div className="mt-4">
            <SubmitButton icon={upload ? "bi-upload" : "bi-check-lg"} className="btn btn-primary">Save</SubmitButton>
          </div>
        </ActionForm>
      </div>
    </div>
  );
  const logo = uploadUrl("logo", v("logo"));
  const favicon = uploadUrl("favicon", v("favicon"));
  const sig = uploadUrl("signatures", v("president_signature"));
  const constitution = uploadUrl("constitution", v("constitution_pdf"));

  return (
    <>
      <h4 className="fw-bold mb-4"><i className="bi bi-gear-fill me-2" />System Settings</h4>
      <Flash />
      <ul className="nav nav-tabs mb-4 flex-nowrap overflow-auto">
        {TABS.map(([k, label, icon]) => (
          <li className="nav-item" key={k}>
            <Link href={`/admin/settings?tab=${k}`} className={`nav-link text-nowrap ${active === k ? "active" : ""} ${k === "danger" ? "text-danger" : ""}`}>
              {icon && <i className={`bi ${icon} me-1`} />}
              {label}
            </Link>
          </li>
        ))}
      </ul>

      {active === "branding" && (
        <Section id="branding" upload>
          <div className="row g-3">
            <Text name="site_name" label="Site Name" />
            <Text name="site_email" label="Contact Email" type="email" />
            <Text name="site_phone" label="Contact Phone" />
            <Text name="site_address" label="Address" />
            <Text name="developer_url" label="Developer URL" help="Linked from 'Developed by TUNEDIK IT TEAM' in the footer." />
            <div className="col-md-6">
              <label className="form-label fw-semibold">Logo</label>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              {logo && <div className="mb-2"><img src={logo} alt="Logo" style={{ maxHeight: 50 }} /></div>}
              <input type="file" name="logo" accept="image/*" className="form-control" />
            </div>
            <div className="col-md-6">
              <label className="form-label fw-semibold">Favicon</label>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              {favicon && <div className="mb-2"><img src={favicon} alt="Favicon" style={{ maxHeight: 32 }} /></div>}
              <input type="file" name="favicon" accept="image/*" className="form-control" />
            </div>
          </div>
        </Section>
      )}

      {active === "social" && (
        <Section id="social">
          <div className="row g-3">
            <Text name="facebook_url" label="Facebook URL" />
            <Text name="twitter_url" label="Twitter / X URL" />
            <Text name="instagram_url" label="Instagram URL" />
            <Text name="linkedin_url" label="LinkedIn URL" />
            <Text name="whatsapp_number" label="WhatsApp Number" help="Shown as the floating chat button, e.g. +2348012345678." />
            <Text name="whatsapp_group_link" label="WhatsApp Group Link" help="Shown to active members on their dashboard." />
          </div>
        </Section>
      )}

      {active === "payment" && (
        <Section id="payment">
          <h6 className="settings-section-title">Registration Fee &amp; Membership Dues</h6>
          <div className="row g-3 mb-4">
            <Text name="registration_fee" label="Registration Fee (₦, one-time)" type="number" />
            <Text name="dues_monthly" label="Monthly Dues (₦)" type="number" help="Quarterly = ×3, Biannual = ×6, Annual = ×12." />
          </div>
          <h6 className="settings-section-title">Paystack Configuration</h6>
          <Check name="enable_paystack_payment" label="Enable online payment (Paystack)" def="1" />
          <div className="row g-3 mb-4">
            <div className="col-md-6">
              <label className="form-label fw-semibold">Paystack Public Key</label>
              <input type="text" name="paystack_public_key" className="form-control" defaultValue={v("paystack_public_key")} placeholder="pk_live_xxxx or pk_test_xxxx" />
              {env("PAYSTACK_PUBLIC_KEY") && <div className="form-text text-success">Set in Vercel (PAYSTACK_PUBLIC_KEY); that value is used instead.</div>}
            </div>
            <Secret name="paystack_secret_key" label="Paystack Secret Key" envVar="PAYSTACK_SECRET_KEY" />
          </div>
          <h6 className="settings-section-title">Bank Transfer Details (Offline Payments)</h6>
          <Check name="enable_offline_payment" label="Enable bank transfer (receipt upload)" def="1" />
          <div className="row g-3">
            <Text name="bank_name" label="Bank Name" />
            <Text name="account_number" label="Account Number" />
            <Text name="account_name" label="Account Name" />
          </div>
        </Section>
      )}

      {active === "smtp" && (
        <Section id="smtp">
          <div className="row g-3">
            <Text name="smtp_host" label="SMTP Host" placeholder="smtp.gmail.com" />
            <Text name="smtp_port" label="SMTP Port" placeholder="587" />
            <Text name="smtp_username" label="SMTP Username" />
            <Secret name="smtp_password" label="SMTP Password" envVar="SMTP_PASSWORD" />
            <Text name="smtp_from_email" label="From Email" type="email" />
            <Text name="smtp_from_name" label="From Name" />
            <div className="col-md-6">
              <label className="form-label fw-semibold">Encryption</label>
              <select name="smtp_encryption" className="form-select" defaultValue={v("smtp_encryption", "tls")}>
                <option value="tls">TLS (port 587)</option>
                <option value="ssl">SSL (port 465)</option>
              </select>
            </div>
            <Secret name="cron_key" label="Cron Key" envVar="CRON_SECRET" />
          </div>
        </Section>
      )}

      {active === "documents" && (
        <Section id="documents" upload>
          <h6 className="fw-semibold mb-3"><i className="bi bi-file-earmark-pdf-fill text-danger me-2" />Alumni Constitution</h6>
          {constitution ? (
            <p className="small">Current file: <a href={constitution} target="_blank">View constitution</a></p>
          ) : (
            <p className="small text-muted">No constitution uploaded yet.</p>
          )}
          <input type="file" name="constitution_pdf" accept="application/pdf" className="form-control" />
          <div className="form-text">PDF only, max 10 MB. Members see it on their dashboard.</div>
        </Section>
      )}

      {active === "popup" && (
        <Section id="popup">
          <h6 className="fw-semibold mb-3"><i className="bi bi-window-stack text-warning me-2" />Homepage Welcome Popup</h6>
          <Check name="welcome_popup_enabled" label="Show the popup to first-time visitors (not logged in)" />
          <div className="mb-3">
            <label className="form-label fw-semibold">Title</label>
            <input type="text" name="welcome_popup_title" className="form-control" defaultValue={v("welcome_popup_title")} />
          </div>
          <label className="form-label fw-semibold">Message</label>
          <textarea name="welcome_popup_content" className="form-control" rows={5} defaultValue={v("welcome_popup_content")} />
        </Section>
      )}

      {active === "idcard" && (
        <Section id="idcard" upload>
          <h6 className="fw-semibold"><i className="bi bi-card-text me-2" />Back of ID Card Content</h6>
          <textarea name="id_card_back_content" className="form-control mb-4" rows={4} defaultValue={v("id_card_back_content")} placeholder="Leave blank for the default wording." />
          <h6 className="fw-semibold"><i className="bi bi-pen me-2" />President&apos;s Signature</h6>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          {sig && <div className="mb-2 p-2 border rounded d-inline-block bg-light"><img src={sig} alt="President's signature" style={{ maxHeight: 50 }} /></div>}
          <input type="file" name="president_signature" accept="image/*" className="form-control" />
        </Section>
      )}

      {active === "member_access" && (
        <Section id="member_access">
          <h6 className="settings-section-title">Election Applications</h6>
          <Check name="allow_unpaid_election_apply" label="Allow members without an active membership to apply for election positions" />
          <Check name="allow_unpaid_vote" label="Allow members without an active membership to vote" />
          <h6 className="settings-section-title">Committee Assignment</h6>
          <Check name="allow_unpaid_committee_assign" label="Allow assigning members without an active membership to committees" />
          <h6 className="settings-section-title">Member Nominations</h6>
          <Check name="allow_member_nominations" label="Allow members to nominate candidates" />
          <h6 className="settings-section-title">Registration</h6>
          <Check name="require_email_verification" label="Require new members to verify their email before logging in" />
          <h6 className="settings-section-title">Anti-Spam Protection (Registration)</h6>
          <div className="row g-3">
            <Text name="recaptcha_site_key" label="reCAPTCHA v2 Site Key" />
            <Secret name="recaptcha_secret_key" label="reCAPTCHA v2 Secret Key" envVar="RECAPTCHA_SECRET_KEY" />
          </div>
        </Section>
      )}

      {active === "danger" && (
        <div className="card border-danger">
          <div className="card-header bg-danger text-white py-3">
            <h6 className="fw-bold mb-0"><i className="bi bi-exclamation-triangle-fill me-2" />Reset Users &amp; Payments</h6>
          </div>
          <div className="card-body">
            <p className="small">
              Permanently deletes <strong>every non-admin user</strong> (with their memberships, loans, votes, forum posts and other records) and{" "}
              <strong>every payment</strong>. Admin accounts and settings are kept. This cannot be undone.
            </p>
            <ActionForm action={dangerResetAction} confirm="Really delete all non-admin users and all payments? This cannot be undone.">
              <label className="form-label fw-semibold">Type <code>RESET ALL DATA</code> to confirm</label>
              <input type="text" name="confirm_phrase" className="form-control mb-3" autoComplete="off" required />
              <SubmitButton icon="bi-trash" className="btn btn-danger">Reset All Data</SubmitButton>
            </ActionForm>
          </div>
        </div>
      )}
    </>
  );
}
