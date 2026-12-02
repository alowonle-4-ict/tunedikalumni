import { requireRole } from "@/lib/auth";
import { ClearPayment } from "@/components/staff/ClearPayment";

export const metadata = { title: "Manual Payment Clearance" };

export default async function Page({ searchParams }: { searchParams: Promise<{ search?: string; user_id?: string }> }) {
  await requireRole("financial_secretary", "admin");
  const sp = await searchParams;
  return <ClearPayment panel="financial" search={(sp.search ?? "").trim()} userId={Number(sp.user_id ?? 0) || 0} />;
}
