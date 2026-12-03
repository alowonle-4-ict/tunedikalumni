import { getCurrentUser } from "@/lib/auth";
import { reportResponse } from "@/lib/exports";

/** /admin/export?type=payments|members|donations|expiring|elections[&format=csv] */
export async function GET(req: Request) {
  const user = await getCurrentUser();
  if (!user || user.role !== "admin") return new Response("Access denied.", { status: 403 });
  return reportResponse(new URL(req.url).searchParams);
}
