import { requireRole } from "@/lib/auth";
import { PaymentsReview } from "@/components/staff/PaymentsReview";

export const metadata = { title: "Manage Payments" };

export default async function Page({ searchParams }: { searchParams: Promise<{ filter?: string; method?: string }> }) {
  await requireRole("admin");
  const sp = await searchParams;
  return <PaymentsReview panel="admin" filter={sp.filter} method={sp.method} />;
}
