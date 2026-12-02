import Link from "next/link";
import { asc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { countriesList, graduationYears, worldCountriesAndStates } from "@/lib/countries";
import { avatarUrl, uploadUrl } from "@/lib/uploads";
import { fmtDate } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { CountryStateFields, SubmitButton } from "@/components/forms";
import { ActionForm, ConfirmButtonForm, FileWithPreview } from "@/components/ActionForm";
import {
  changePassword,
  removeAvatar,
  removeSignature,
  updateNextOfKin,
  updateProfile,
  uploadAvatar,
  uploadSignature,
} from "../actions";

export const metadata = { title: "My Profile" };

const RELATIONSHIPS = ["Spouse", "Parent", "Child", "Sibling", "Guardian", "Relative", "Friend", "Other"];

export default async function ProfilePage() {
  const user = await requireUser();
  const db = await getDb();
  const committees = await db
    .select({
      id: schema.committees.id,
      name: schema.committees.name,
      status: schema.committees.status,
      startDate: schema.committees.startDate,
      endDate: schema.committees.endDate,
      role: schema.committeeMembers.role,
    })
    .from(schema.committeeMembers)
    .innerJoin(schema.committees, eq(schema.committees.id, schema.committeeMembers.committeeId))
    .where(eq(schema.committeeMembers.userId, user.id))
    .orderBy(asc(schema.committees.startDate));

  const countries = countriesList();
  const known = countries.includes(user.country);
  const statesByCountry = Object.fromEntries(Object.entries(worldCountriesAndStates).map(([c, m]) => [c, Object.keys(m)]));
  const avatar = avatarUrl(user);
  const sig = uploadUrl("member_signatures", user.signatureFile);
  const maxDob = new Date(Date.now() - 10 * 365.25 * 86400000).toISOString().slice(0, 10);

  return (
    <div style={{ maxWidth: 760 }}>
      <Flash />

      <div className="card mb-4">
        <div className="card-body">
          <div className="d-flex align-items-center gap-4 flex-wrap">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={avatar} alt="Profile picture" style={{ width: 100, height: 100, objectFit: "cover", borderRadius: "50%", border: "3px solid var(--bs-primary)" }} />
            <div className="flex-grow-1">
              <h4 className="fw-bold mb-0">
                {user.firstName} {user.lastName}
              </h4>
              <div className="text-muted small mt-1">{user.email}</div>
              {user.matricNumber && (
                <div className="small mt-1">
                  <span className="badge bg-secondary">
                    <i className="bi bi-hash me-1" />
                    {user.matricNumber}
                  </span>
                </div>
              )}
            </div>
            <div className="d-flex flex-column gap-2 flex-shrink-0">
              <button className="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#avatarModal">
                <i className="bi bi-camera-fill me-1" />
                Change Photo
              </button>
              {user.profilePicture && (
                <ConfirmButtonForm action={removeAvatar} confirm="Remove your profile picture?" className="btn btn-sm btn-outline-danger w-100">
                  <i className="bi bi-trash me-1" />
                  Remove
                </ConfirmButtonForm>
              )}
            </div>
          </div>
        </div>
      </div>

      <div className="card mb-4">
        <div className="card-header bg-white py-3">
          <h6 className="fw-bold mb-0">
            <i className="bi bi-pencil-square me-2" />
            Personal Information
          </h6>
        </div>
        <div className="card-body">
          <ActionForm action={updateProfile}>
            <div className="row g-3">
              <div className="col-12 col-sm-6">
                <label className="form-label">First Name <span className="text-danger">*</span></label>
                <input type="text" name="first_name" className={`form-control${user.isDemo ? " bg-light" : ""}`} defaultValue={user.firstName} required readOnly={user.isDemo} />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Last Name <span className="text-danger">*</span></label>
                <input type="text" name="last_name" className={`form-control${user.isDemo ? " bg-light" : ""}`} defaultValue={user.lastName} required readOnly={user.isDemo} />
                {user.isDemo && <div className="form-text">Name is locked for the shared demo account.</div>}
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Email</label>
                <input type="email" className="form-control bg-light" value={user.email ?? ""} disabled />
                <div className="form-text">Email cannot be changed.</div>
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Phone</label>
                <input type="tel" name="phone" className="form-control" defaultValue={user.phone ?? ""} />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Matric Number</label>
                <input type="text" name="matric_number" className="form-control" defaultValue={user.matricNumber ?? ""} placeholder="e.g. UNI/2015/001" />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Department / Faculty</label>
                <input type="text" name="department" className="form-control" defaultValue={user.department ?? ""} />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Graduation Year</label>
                <select name="graduation_year" className="form-select" defaultValue={user.graduationYear ?? ""}>
                  <option value="">— Select Year —</option>
                  {graduationYears().map((y) => (
                    <option key={y} value={y}>{y}</option>
                  ))}
                </select>
              </div>
              <CountryStateFields
                countries={countries}
                statesByCountry={statesByCountry}
                defaultCountry={known ? user.country : "Other"}
                defaultCustom={known ? "" : user.country}
                defaultState={user.state ?? ""}
              />
              <div className="col-12 col-sm-6">
                <label className="form-label"><i className="bi bi-briefcase me-1" />Current Job Role / Occupation</label>
                <input type="text" name="current_job_role" className="form-control" defaultValue={user.currentJobRole ?? ""} placeholder="e.g. Software Engineer, Civil Servant, Doctor" />
                <div className="form-text">This appears on your ID card and in the member directory.</div>
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label"><i className="bi bi-cake2 me-1" />Date of Birth</label>
                <input type="date" name="date_of_birth" className="form-control" defaultValue={user.dateOfBirth ?? ""} max={maxDob} />
                <div className="form-text">Used to celebrate your birthday on the home page.</div>
              </div>
              <div className="col-12">
                <SubmitButton icon="bi-check-lg" className="btn btn-primary">Save Changes</SubmitButton>
              </div>
            </div>
          </ActionForm>
        </div>
      </div>

      <div className="card mb-4" id="next-of-kin">
        <div className="card-header bg-white py-3">
          <h6 className="fw-bold mb-0"><i className="bi bi-people me-2" />Next of Kin</h6>
        </div>
        <div className="card-body">
          <p className="text-muted small mb-3">This information is kept confidential and will only be used in emergency situations.</p>
          <ActionForm action={updateNextOfKin}>
            <div className="row g-3">
              <div className="col-12 col-sm-6">
                <label className="form-label">Full Name</label>
                <input type="text" name="nok_name" className="form-control" defaultValue={user.nokName ?? ""} placeholder="e.g. Jane Doe" />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Relationship</label>
                <select name="nok_relationship" className="form-select" defaultValue={user.nokRelationship ?? ""}>
                  <option value="">— Select —</option>
                  {RELATIONSHIPS.map((r) => (
                    <option key={r} value={r}>{r}</option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Phone Number</label>
                <input type="tel" name="nok_phone" className="form-control" defaultValue={user.nokPhone ?? ""} placeholder="e.g. 08012345678" />
              </div>
              <div className="col-12 col-sm-6">
                <label className="form-label">Email Address</label>
                <input type="email" name="nok_email" className="form-control" defaultValue={user.nokEmail ?? ""} placeholder="Optional" />
              </div>
              <div className="col-12">
                <label className="form-label">Address</label>
                <textarea name="nok_address" className="form-control" rows={2} defaultValue={user.nokAddress ?? ""} placeholder="Optional — residential address" />
              </div>
              <div className="col-12">
                <SubmitButton icon="bi-check-lg" className="btn btn-primary">Save Next of Kin</SubmitButton>
              </div>
            </div>
          </ActionForm>
        </div>
      </div>

      <div className="card mb-4">
        <div className="card-header bg-white py-3">
          <h6 className="fw-bold mb-0"><i className="bi bi-key me-2" />Change Password</h6>
        </div>
        <div className="card-body">
          {user.isDemo ? (
            <div className="alert alert-secondary small mb-0">
              <i className="bi bi-lock-fill me-1" />
              Password changes are disabled for the shared demo account.
            </div>
          ) : (
            <ActionForm action={changePassword}>
              <div className="row g-3">
                <div className="col-12">
                  <label className="form-label">Current Password</label>
                  <input type="password" name="current_password" className="form-control" required />
                </div>
                <div className="col-12 col-sm-6">
                  <label className="form-label">New Password</label>
                  <input type="password" name="new_password" className="form-control" minLength={8} required />
                </div>
                <div className="col-12 col-sm-6">
                  <label className="form-label">Confirm New Password</label>
                  <input type="password" name="confirm_password" className="form-control" required />
                </div>
                <div className="col-12">
                  <SubmitButton icon="bi-shield-lock" className="btn btn-outline-danger">Change Password</SubmitButton>
                </div>
              </div>
            </ActionForm>
          )}
        </div>
      </div>

      <div className="card mb-4" id="signature">
        <div className="card-header bg-white py-3 d-flex align-items-center justify-content-between">
          <h6 className="fw-bold mb-0"><i className="bi bi-pen-fill me-2 text-primary" />My Signature</h6>
          {sig && (
            <ConfirmButtonForm action={removeSignature} confirm="Remove your signature?" className="btn btn-sm btn-outline-danger">
              <i className="bi bi-trash me-1" />
              Remove
            </ConfirmButtonForm>
          )}
        </div>
        <div className="card-body">
          <p className="text-muted small mb-3">
            Upload an image of your handwritten signature. It will appear on your membership ID card.
            <br />
            For best results, sign on white paper, take a clear photo, and crop tightly around the signature. <strong>PNG with white background</strong> works best.
          </p>
          {sig ? (
            <div className="mb-3 p-3 border rounded bg-light d-inline-block">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={sig} alt="My Signature" style={{ maxHeight: 70, maxWidth: 260, objectFit: "contain", display: "block" }} />
              <div className="text-muted mt-2" style={{ fontSize: ".72rem" }}>
                <i className="bi bi-check-circle-fill text-success me-1" />
                Signature on file
              </div>
            </div>
          ) : (
            <div className="alert alert-info small py-2">
              <i className="bi bi-info-circle me-1" />
              No signature uploaded yet — a blank line will appear on your ID card.
            </div>
          )}
          <ActionForm action={uploadSignature} className="mt-3">
            <div className="d-flex gap-3 align-items-end flex-wrap">
              <div>
                <label className="form-label fw-semibold small">{sig ? "Replace Signature Image" : "Upload Signature Image"}</label>
                <FileWithPreview name="signature_image" accept="image/png,image/jpeg,image/gif,image/webp" maxMB={2} required className="form-control form-control-sm" previewStyle={{ maxHeight: 60, background: "#fff" }} />
                <div className="form-text">PNG/JPG/GIF/WebP · max 2 MB</div>
              </div>
              <div className="mb-3">
                <SubmitButton icon="bi-upload" className="btn btn-primary btn-sm">{sig ? "Replace" : "Upload"}</SubmitButton>
              </div>
            </div>
          </ActionForm>
        </div>
      </div>

      {committees.length > 0 && (
        <div className="card mt-0">
          <div className="card-header bg-white py-3">
            <h6 className="fw-bold mb-0"><i className="bi bi-people-fill me-2 text-primary" />Committee Participation</h6>
          </div>
          <div className="card-body p-0">
            <div className="list-group list-group-flush">
              {committees.map((c) => (
                <div key={c.id} className={`list-group-item py-3 ${c.status === "dissolved" ? "text-muted" : ""}`}>
                  <div className="d-flex align-items-center justify-content-between gap-2">
                    <div>
                      <div className="fw-semibold small">
                        <i className={`bi ${c.role === "chair" ? "bi-person-badge-fill text-warning" : "bi-person text-muted"} me-1`} />
                        {c.name}
                      </div>
                      <div className="text-muted mt-1" style={{ fontSize: ".75rem" }}>
                        {fmtDate(c.startDate)} {c.endDate ? `— ${fmtDate(c.endDate)}` : "— Present"}
                      </div>
                    </div>
                    <div className="text-end flex-shrink-0">
                      <span className={`badge bg-${c.role === "chair" ? "warning text-dark" : "secondary"} d-block mb-1`}>{c.role === "chair" ? "Chair" : "Member"}</span>
                      <span className={`badge bg-${{ active: "success", completed: "primary", dissolved: "secondary" }[c.status]}`}>{c.status[0].toUpperCase() + c.status.slice(1)}</span>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      <p className="mt-4">
        <Link href="/dashboard" className="text-decoration-none text-muted small">
          <i className="bi bi-arrow-left me-1" />
          Back to Dashboard
        </Link>
      </p>

      <div className="modal fade" id="avatarModal" tabIndex={-1}>
        <div className="modal-dialog modal-sm">
          <div className="modal-content">
            <ActionForm action={uploadAvatar}>
              <div className="modal-header">
                <h6 className="modal-title fw-bold"><i className="bi bi-camera-fill me-2" />Upload Profile Photo</h6>
                <button type="button" className="btn-close" data-bs-dismiss="modal" />
              </div>
              <div className="modal-body text-center">
                <div className="mb-3 text-start">
                  <label className="form-label small fw-semibold">Choose image</label>
                  <FileWithPreview name="profile_picture" accept="image/jpeg,image/png,image/gif,image/webp" maxMB={2} className="form-control form-control-sm" previewStyle={{ width: 100, height: 100, objectFit: "cover", borderRadius: "50%" }} />
                  <div className="form-text">JPEG, PNG, GIF or WebP — max 2 MB</div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <SubmitButton icon="bi-upload" className="btn btn-primary btn-sm">Upload</SubmitButton>
              </div>
            </ActionForm>
          </div>
        </div>
      </div>
    </div>
  );
}
