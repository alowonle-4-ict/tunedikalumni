import Link from "next/link";
import { redirect } from "next/navigation";
import { requireUser } from "@/lib/auth";
import { DUES_LABELS, DUES_PERIODS, feeSettings, getMembership, hasPaidRegistration } from "@/lib/membership";
import { paystackEnabled } from "@/lib/paystack";
import { getSetting } from "@/lib/settings";
import { Flash } from "@/components/Flash";
import { PaymentForm } from "./PaymentForm";

export const metadata = { title: "Membership Payment" };

export default async function PaymentPage() {
  const user = await requireUser();
  const membership = await getMembership(user.id);
  if (membership?.status === "active") {
    // Flash cookies can't be set during render; the dashboard shows the reason instead.
    redirect("/dashboard?paid=active");
  }
  const [fees, registered, online, offlineSetting, bankName, accNum, accName] = await Promise.all([
    feeSettings(),
    hasPaidRegistration(user.id),
    paystackEnabled(),
    getSetting("enable_offline_payment", "1"),
    getSetting("bank_name"),
    getSetting("account_number"),
    getSetting("account_name"),
  ]);
  const offline = offlineSetting === "1";
  return (
    <div style={{ maxWidth: 720 }}>
      <div className="mb-4">
        <Link href="/dashboard" className="text-decoration-none text-muted small">
          <i className="bi bi-arrow-left me-1" />
          Back to Dashboard
        </Link>
      </div>
      <Flash />
      <PaymentForm
        type={registered ? "dues" : "registration"}
        registrationFee={fees.registrationFee}
        periods={DUES_PERIODS.map((p) => ({ value: p, label: DUES_LABELS[p], amount: fees.periodAmounts[p] }))}
        online={online}
        offline={offline}
        bank={bankName && accNum ? { bankName, accNum, accName } : null}
      />
    </div>
  );
}
