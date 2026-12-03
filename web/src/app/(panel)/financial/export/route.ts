import { getCurrentUser } from "@/lib/auth";
import { reportResponse } from "@/lib/exports";

/** /financial/export?type=payments|members|donations[&format=csv] */
export async function GET(req: Request) {
  const user = await getCurrentUser();
  if (!user || (user.role !== "admin" && user.role !== "financial_secretary")) return new Response("Access denied.", { status: 403 });
  const params = new URL(req.url).searchParams;
  // The finance panel only offers money reports (election results are admin-only).
  if (!["payments", "members", "donations", "expiring"].includes(params.get("type") ?? "payments")) return new Response("Access denied.", { status: 403 });
  return reportResponse(params);
}
