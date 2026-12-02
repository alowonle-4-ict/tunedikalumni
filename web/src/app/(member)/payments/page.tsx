import Link from "next/link";
import { desc, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { uploadUrl } from "@/lib/uploads";
import { fmtDateTime, naira, ucfirst } from "@/lib/format";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Payment History" };

export default async function PaymentsPage() {
  const user = await requireUser();
  const db = await getDb();
  const payments = await db.select().from(schema.payments).where(eq(schema.payments.userId, user.id)).orderBy(desc(schema.payments.createdAt));
  return (
    <>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h2 className="fw-bold mb-0">
          <i className="bi bi-receipt me-2" style={{ color: "var(--primary)" }} />
          Payment History
        </h2>
        <Link href="/payment" className="btn btn-primary btn-sm">
          <i className="bi bi-plus-lg me-1" /> New Payment
        </Link>
      </div>
      <Flash />
      <div className="card">
        <div className="card-body p-0">
          {payments.length ? (
            <div className="table-responsive">
              <table className="table table-custom mb-0">
                <thead>
                  <tr><th>#</th><th>Date</th><th>Reference</th><th>Amount</th><th>Method</th><th>Status</th><th>Receipt</th></tr>
                </thead>
                <tbody>
                  {payments.map((p, i) => {
                    const file = uploadUrl("receipts", p.receiptFile);
                    const isPdf = /\.pdf($|\?)/i.test(p.receiptFile ?? "");
                    return (
                      <tr key={p.id}>
                        <td className="text-muted small">{i + 1}</td>
                        <td className="small">{fmtDateTime(p.createdAt)}</td>
                        <td><code className="small">{p.reference}</code></td>
                        <td className="fw-semibold">{naira(p.amount)}</td>
                        <td><span className="badge bg-light text-dark text-capitalize">{p.method}</span></td>
                        <td><span className={`status-badge badge-${p.status}`}>{ucfirst(p.status)}</span></td>
                        <td>
                          {p.status === "success" ? (
                            <a href={`/receipt/${p.id}`} target="_blank" className="btn btn-sm btn-outline-primary">
                              <i className="bi bi-receipt me-1" />
                              View
                            </a>
                          ) : file ? (
                            isPdf ? (
                              <a href={file} target="_blank" className="btn btn-sm btn-outline-secondary">
                                <i className="bi bi-file-earmark-pdf" /> PDF
                              </a>
                            ) : (
                              <a href={file} target="_blank">
                                {/* eslint-disable-next-line @next/next/no-img-element */}
                                <img src={file} className="receipt-thumb" alt="Receipt" />
                              </a>
                            )
                          ) : (
                            <span className="text-muted small">—</span>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          ) : (
            <div className="text-center py-5 text-muted">
              <i className="bi bi-inbox fs-1" />
              <p className="mt-2">No payment records yet.</p>
              <Link href="/payment" className="btn btn-primary btn-sm">Make Payment</Link>
            </div>
          )}
        </div>
      </div>
    </>
  );
}
