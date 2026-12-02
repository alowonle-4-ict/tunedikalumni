import { requireRole } from "@/lib/auth";
import { BulkUploadForm } from "./BulkUploadForm";

export const metadata = { title: "Bulk Upload Users" };

export default async function BulkUploadPage() {
  await requireRole("admin");
  return (
    <>
      <div className="mb-4">
        <h4 className="fw-bold mb-1"><i className="bi bi-file-earmark-spreadsheet me-2" />Bulk Upload Users</h4>
        <p className="text-muted small mb-0">Create many member accounts at once from a CSV file of names and phone numbers.</p>
      </div>
      <div className="row g-4">
        <div className="col-lg-7">
          <div className="card shadow-sm">
            <div className="card-body">
              <BulkUploadForm />
            </div>
          </div>
        </div>
        <div className="col-lg-5">
          <div className="card">
            <div className="card-body small">
              <h6 className="fw-bold mb-3"><i className="bi bi-info-circle me-1 text-primary" />How it works</h6>
              <ol className="ps-3 mb-3">
                <li className="mb-2">The CSV needs three columns: <strong>First Name, Last Name, Phone</strong>. A header row is optional.</li>
                <li className="mb-2">Each new member can log in with their <strong>phone number</strong> and the default password <code>12345678</code>.</li>
                <li className="mb-2">On first login they must set their own email address and a new password.</li>
                <li>Rows with a missing name or phone, or a phone number that already exists, are skipped and listed.</li>
              </ol>
              <a href="/admin/bulk-upload/template" className="btn btn-outline-primary btn-sm"><i className="bi bi-download me-1" />Download CSV Template</a>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
