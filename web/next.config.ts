import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Embedded Postgres for local testing loads its own WebAssembly files; keep it out of the bundle.
  serverExternalPackages: ["@electric-sql/pglite"],
  // Old PHP URLs keep working after cut-over (bookmarks, emailed links).
  async redirects() {
    return [
      { source: "/pages/login.php", destination: "/login", permanent: true },
      { source: "/pages/register.php", destination: "/register", permanent: true },
      { source: "/pages/logout.php", destination: "/logout", permanent: true },
      { source: "/pages/dashboard.php", destination: "/dashboard", permanent: true },
      { source: "/pages/forgot_password.php", destination: "/forgot-password", permanent: true },
      { source: "/pages/reset_password.php", destination: "/reset-password", permanent: true },
      { source: "/pages/verify_email.php", destination: "/verify-email", permanent: true },
      { source: "/pages/verify_2fa.php", destination: "/verify-2fa", permanent: true },
      { source: "/pages/first_login_setup.php", destination: "/first-login-setup", permanent: true },
      { source: "/pages/terms.php", destination: "/terms", permanent: true },
      { source: "/pages/profile.php", destination: "/profile", permanent: true },
      { source: "/pages/payment.php", destination: "/payment", permanent: true },
      { source: "/pages/payment_verify.php", destination: "/payment/verify", permanent: true },
      { source: "/pages/payments.php", destination: "/payments", permanent: true },
      { source: "/pages/directory.php", destination: "/directory", permanent: true },
      { source: "/pages/id_card.php", destination: "/id-card", permanent: true },
      { source: "/pages/member_profile.php", destination: "/member-profile", permanent: true },
      { source: "/pages/receipt.php", has: [{ type: "query", key: "id", value: "(?<id>[0-9]+)" }], destination: "/receipt/:id", permanent: true },
      { source: "/admin/index.php", destination: "/admin", permanent: true },
      { source: "/admin/users.php", destination: "/admin/users", permanent: true },
      { source: "/admin/bulk_upload_users.php", destination: "/admin/bulk-upload", permanent: true },
      { source: "/admin/payments.php", destination: "/admin/payments", permanent: true },
      { source: "/admin/clear_payment.php", destination: "/admin/clear-payment", permanent: true },
      { source: "/admin/memberships.php", destination: "/admin/memberships", permanent: true },
      { source: "/admin/reports.php", destination: "/admin/reports", permanent: true },
      { source: "/admin/export.php", destination: "/admin/export", permanent: true },
      { source: "/admin/audit_log.php", destination: "/admin/audit-log", permanent: true },
      { source: "/admin/broadcast.php", destination: "/admin/broadcast", permanent: true },
      { source: "/admin/bulk_email.php", destination: "/admin/bulk-email", permanent: true },
      { source: "/admin/settings.php", destination: "/admin/settings", permanent: true },
      { source: "/financial/index.php", destination: "/financial", permanent: true },
      { source: "/financial/payments.php", destination: "/financial/payments", permanent: true },
      { source: "/financial/clear_payment.php", destination: "/financial/clear-payment", permanent: true },
      { source: "/financial/report.php", destination: "/financial/report", permanent: true },
      { source: "/financial/export.php", destination: "/financial/export", permanent: true },
      { source: "/index.php", destination: "/", permanent: true },
    ];
  },
};

export default nextConfig;
