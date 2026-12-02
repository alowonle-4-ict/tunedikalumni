import { getCurrentUser } from "@/lib/auth";

export async function GET() {
  const user = await getCurrentUser();
  if (!user || user.role !== "admin") return new Response("Access denied.", { status: 403 });
  return new Response("First Name,Last Name,Phone\r\nJane,Doe,08012345678\r\n", {
    headers: { "Content-Type": "text/csv", "Content-Disposition": 'attachment; filename="bulk_users_template.csv"' },
  });
}
