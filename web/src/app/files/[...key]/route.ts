import { and, eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { getCurrentUser } from "@/lib/auth";
import { readUpload, useBlob } from "@/lib/storage";
import { canReadCommitteeFile } from "@/lib/community";

/** Folders anyone may view (shown on public pages); everything else needs a login. */
const PUBLIC_FOLDERS = new Set(["avatars", "logo", "favicon", "signatures", "constitution", "events"]);

/**
 * Serves private uploads after a permission check (replaces PHP api/serve_file.php).
 *  receipts/…           the payer, admins, financial secretary
 *  member_signatures/…  the member, admins
 *  committee_reports/…  members of that committee, admins, financial secretary
 *  loan_receipts/…      the borrower, admins, financial secretary
 *  avatars, logo, …     anyone (public pages show them)
 *  everything else      any logged-in member
 */
export async function GET(_req: Request, { params }: { params: Promise<{ key: string[] }> }) {
  const pathname = (await params).key.map(decodeURIComponent).join("/");
  const folder = pathname.split("/")[0];
  const prefix = useBlob() ? "blob:" : "local:";
  if (PUBLIC_FOLDERS.has(folder)) {
    const file = await readUpload(`${prefix}${pathname}`);
    if (!file) return new Response("File not found.", { status: 404 });
    return new Response(file.body as BodyInit, {
      headers: { "Content-Type": file.contentType, "Cache-Control": "public, max-age=86400", "X-Content-Type-Options": "nosniff" },
    });
  }

  const user = await getCurrentUser();
  if (!user) return new Response("Please log in.", { status: 401 });
  const value = `${prefix}${pathname}`;
  const staff = user.role === "admin" || user.role === "financial_secretary";
  const db = await getDb();

  if (folder === "receipts" && !staff) {
    const [own] = await db
      .select({ id: schema.payments.id })
      .from(schema.payments)
      .where(and(eq(schema.payments.userId, user.id), eq(schema.payments.receiptFile, value)))
      .limit(1);
    if (!own) return new Response("Access denied.", { status: 403 });
  }
  if (folder === "member_signatures" && user.role !== "admin") {
    const [own] = await db
      .select({ id: schema.users.id })
      .from(schema.users)
      .where(and(eq(schema.users.id, user.id), eq(schema.users.signatureFile, value)))
      .limit(1);
    if (!own) return new Response("Access denied.", { status: 403 });
  }

  if (folder === "loan_receipts" && !staff) {
    const [own] = await db
      .select({ id: schema.loanRepayments.id })
      .from(schema.loanRepayments)
      .innerJoin(schema.loans, eq(schema.loans.id, schema.loanRepayments.loanId))
      .where(and(eq(schema.loans.userId, user.id), eq(schema.loanRepayments.receiptFile, value)))
      .limit(1);
    if (!own) return new Response("Access denied.", { status: 403 });
  }
  if (folder === "committee_reports" && !(await canReadCommitteeFile(user, value))) {
    return new Response("Access denied.", { status: 403 });
  }

  const file = await readUpload(value);
  if (!file) return new Response("File not found.", { status: 404 });
  return new Response(file.body as BodyInit, {
    headers: {
      "Content-Type": file.contentType,
      "Content-Disposition": "inline",
      "Cache-Control": "private, no-store",
      "X-Content-Type-Options": "nosniff",
    },
  });
}
