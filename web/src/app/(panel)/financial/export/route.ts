import { getCurrentUser } from "@/lib/auth";
import { reportResponse } from "@/lib/exports";

/** /financial/export?type=payments|members|donations[&format=csv] */
export async function GET(req: Request) {
  const user = await getCurrentUser();
  if (!user || (user.role !== "admin" && user.role !== "financial_secretary")) return new Response("Access denied.", { status: 403 });
  return reportResponse(new URL(req.url).searchParams);
}
