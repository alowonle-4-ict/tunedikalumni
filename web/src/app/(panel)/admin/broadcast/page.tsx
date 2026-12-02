import { requireRole } from "@/lib/auth";
import { Flash } from "@/components/Flash";
import { ActionForm } from "@/components/ActionForm";
import { SubmitButton } from "@/components/forms";
import { broadcastAction } from "../../actions";

export const metadata = { title: "Broadcast Notification" };

export default async function BroadcastPage() {
  await requireRole("admin");
  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-broadcast me-2 text-primary" />Broadcast Notification</h4>
        <p className="text-muted small mb-0">Send an in-app notification to all or specific groups of members.</p>
      </div>
      <Flash />
      <div className="row">
        <div className="col-lg-7">
          <div className="card shadow-sm">
            <div className="card-body">
              <ActionForm action={broadcastAction}>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Title <span className="text-danger">*</span></label>
                  <input type="text" name="title" className="form-control" maxLength={120} required placeholder="e.g. Annual General Meeting Reminder" />
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Message <span className="text-danger">*</span></label>
                  <textarea name="message" className="form-control" rows={4} maxLength={500} required placeholder="Full notification message..." />
                  <div className="form-text">Max 500 characters.</div>
                </div>
                <div className="mb-3">
                  <label className="form-label fw-semibold">Link <span className="text-muted fw-normal">(optional)</span></label>
                  <input type="text" name="link" className="form-control" placeholder="e.g. /events (relative path or full URL)" />
                  <div className="form-text">If set, clicking the notification takes users to this page.</div>
                </div>
                <div className="row g-3 mb-3">
                  <div className="col-sm-6">
                    <label className="form-label fw-semibold">Type</label>
                    <select name="type" className="form-select" defaultValue="info">
                      <option value="info">Info (blue)</option>
                      <option value="success">Success (green)</option>
                      <option value="warning">Warning (yellow)</option>
                      <option value="danger">Alert (red)</option>
                    </select>
                  </div>
                  <div className="col-sm-6">
                    <label className="form-label fw-semibold">Send To</label>
                    <select name="audience" className="form-select" defaultValue="all">
                      <option value="all">All Members</option>
                      <option value="member">Regular Members only</option>
                      <option value="financial_secretary">Financial Secretaries only</option>
                      <option value="nec_member">NEC Members only</option>
                      <option value="admin">Admins only</option>
                    </select>
                  </div>
                </div>
                <SubmitButton icon="bi-send" className="btn btn-primary">Send Notification</SubmitButton>
              </ActionForm>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
