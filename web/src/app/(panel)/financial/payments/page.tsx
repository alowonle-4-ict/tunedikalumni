import { requireRole } from "@/lib/auth";
import { PaymentsReview } from "@/components/staff/PaymentsReview";

export const metadata = { title: "Payment Verification" };

export default async function Page({ searchParams }: { searchParams: Promise<{ filter?: string; method?: string }> }) {
  await requireRole("financial_secretary", "admin");
  const sp = await searchParams;
  return <PaymentsReview panel="financial" filter={sp.filter} method={sp.method} />;
}
