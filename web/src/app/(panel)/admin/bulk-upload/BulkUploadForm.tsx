"use client";
import { useActionState } from "react";
import { ErrorList, SubmitButton } from "@/components/forms";
import { bulkUploadUsers, type BulkUploadState } from "../../actions";

export function BulkUploadForm() {
  const [state, action] = useActionState<BulkUploadState, FormData>(bulkUploadUsers, {});
  return (
    <>
      <ErrorList errors={state.errors} />
      {state.created !== undefined && (
        <div className={`alert ${state.skipped?.length ? "alert-warning" : "alert-success"}`}>
          <strong>{state.created}</strong> account(s) created.
          {!!state.skipped?.length && (
            <>
              {" "}<strong>{state.skipped.length}</strong> row(s) skipped:
              <ul className="mb-0 mt-2 small">
                {state.skipped.map((s) => (
                  <li key={s}>{s}</li>
                ))}
              </ul>
            </>
          )}
        </div>
      )}
      <form action={action}>
        <div className="mb-3">
          <label className="form-label fw-semibold">CSV File <span className="text-danger">*</span></label>
          <input type="file" name="csv_file" accept=".csv,text/csv" className="form-control" required />
          <div className="form-text">Columns: First Name, Last Name, Phone. Max 5 MB.</div>
        </div>
        <SubmitButton icon="bi-upload" className="btn btn-primary">Upload &amp; Create Accounts</SubmitButton>
      </form>
    </>
  );
}
