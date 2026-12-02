import { notFound, redirect } from "next/navigation";
import { eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { getSettings } from "@/lib/settings";
import { uploadUrl } from "@/lib/uploads";
import { fmtDate, naira } from "@/lib/format";
import { PrintButton } from "@/components/PrintButton";

export const metadata = { title: "Receipt" };

const METHOD_LABEL: Record<string, string> = {
  paystack: "Paystack (Online)",
  offline: "Offline Bank Transfer",
  bank_transfer: "Bank Transfer",
  cash: "Cash",
  cheque: "Cheque",
  manual: "Manual Entry",
};

/** Official receipt for a successful payment (port of pages/receipt.php). */
export default async function ReceiptPage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  const id = Number((await params).id);
  if (!Number.isInteger(id) || id <= 0) notFound();
  const db = await getDb();
  const [p] = await db
    .select({
      payment: schema.payments,
      firstName: schema.users.firstName,
      lastName: schema.users.lastName,
      email: schema.users.email,
      phone: schema.users.phone,
      state: schema.users.state,
      country: schema.users.country,
      membershipId: schema.memberships.membershipId,
      start: schema.memberships.membershipStartDate,
      expiry: schema.memberships.membershipExpiryDate,
      approverFirst: sql<string | null>`a.first_name`,
      approverLast: sql<string | null>`a.last_name`,
    })
    .from(schema.payments)
    .innerJoin(schema.users, eq(schema.users.id, schema.payments.userId))
    .leftJoin(schema.memberships, eq(schema.memberships.userId, schema.payments.userId))
    .leftJoin(sql`users a`, sql`a.id = ${schema.payments.approvedBy}`)
    .where(eq(schema.payments.id, id))
    .limit(1);
  if (!p) notFound();
  const staff = user.role === "admin" || user.role === "financial_secretary";
  if (!staff && p.payment.userId !== user.id) redirect("/payments");
  if (p.payment.status !== "success") redirect("/payments");

  const s = await getSettings();
  const siteName = s.site_name || "TUNEDIK Alumni";
  const logo = uploadUrl("logo", s.logo);
  const receiptNo = `RCP-${String(p.payment.id).padStart(6, "0")}`;
  const approver = p.approverFirst ? `${p.approverFirst} ${p.approverLast}` : null;
  const generated = new Date().toLocaleString("en-GB", { day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit", timeZone: "Africa/Lagos" });

  return (
    <div className="receipt-root py-1">
      <link rel="stylesheet" href="/receipt.css" precedence="default" />
      <div className="print-actions">
        <a href="/payments" className="btn-back">← Back</a>
        <PrintButton className="btn-print" label="🖨 Print / Save as PDF" />
      </div>
      <div className="page">
        <div className="receipt-header">
          <div>
            <div className="org-name">{siteName}</div>
            <div className="org-meta">
              {s.site_email && <>{s.site_email} &nbsp;|&nbsp; </>}
              {s.site_phone && <>{s.site_phone} &nbsp;|&nbsp; </>}
              {s.site_address || "Nigeria"}
            </div>
          </div>
          {logo && (
            <div className="logo">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={logo} alt="Logo" />
            </div>
          )}
        </div>
        <div className="receipt-title-bar">
          <span className="title">OFFICIAL RECEIPT</span>
          <span>Receipt No: <strong>{receiptNo}</strong></span>
        </div>
        <div className="receipt-body">
          <div className="amount-box">
            <div>
              <div className="amount-label">Amount Paid</div>
              <span className="badge-success">✓ Payment Successful</span>
            </div>
            <div className="amount-value">{naira(p.payment.amount)}</div>
          </div>
          <Section title="Member Information">
            <Item label="Full Name" value={`${p.firstName} ${p.lastName}`} />
            {p.membershipId && <Item label="Membership ID" value={p.membershipId} />}
            <Item label="Email" value={p.email ?? "—"} />
            {p.phone && <Item label="Phone" value={p.phone} />}
            {p.state && <Item label="State" value={p.state + (p.country && p.country !== "Nigeria" ? `, ${p.country}` : "")} />}
          </Section>
          <Section title="Payment Details">
            <Item label="Payment Date" value={fmtDate(p.payment.approvedAt ?? p.payment.createdAt)} />
            <Item label="Payment Method" value={METHOD_LABEL[p.payment.method] ?? p.payment.method} />
            {p.payment.reference && <Item label="Reference" value={p.payment.reference} mono />}
            {p.payment.paystackReference && <Item label="Paystack Reference" value={p.payment.paystackReference} mono />}
            {approver && <Item label="Verified By" value={approver} />}
          </Section>
          {p.start && p.expiry && (
            <Section title="Membership Period">
              <Item label="Start Date" value={fmtDate(p.start)} />
              <Item label="Expiry Date" value={fmtDate(p.expiry)} />
            </Section>
          )}
          {p.payment.notes && (
            <div className="section">
              <div className="section-title">Notes</div>
              <p style={{ color: "#555" }}>{p.payment.notes}</p>
            </div>
          )}
        </div>
        <div className="receipt-footer">
          <div>
            <div>Generated on {generated}</div>
            <div style={{ marginTop: 3 }}>This is an official receipt of {siteName}.</div>
          </div>
          <div className="signature-block">
            <div style={{ borderTop: "1px solid #999", paddingTop: 4, minWidth: 120, textAlign: "center" }}>
              <div className="sig-name">{approver ?? siteName}</div>
              <div style={{ fontSize: 10, color: "#888" }}>Authorised Signatory</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="section">
      <div className="section-title">{title}</div>
      <div className="info-grid">{children}</div>
    </div>
  );
}

function Item({ label, value, mono }: { label: string; value: string; mono?: boolean }) {
  return (
    <div className="info-item">
      <div className="label">{label}</div>
      <div className="value" style={mono ? { fontFamily: "monospace", fontSize: 11 } : undefined}>{value}</div>
    </div>
  );
}
