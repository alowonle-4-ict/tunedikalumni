import type { Metadata } from "next";
import Script from "next/script";
import { getSetting } from "@/lib/settings";
import { uploadUrl } from "@/lib/uploads";

export async function generateMetadata(): Promise<Metadata> {
  const siteName = await getSetting("site_name", "TUNEDIK Alumni");
  const favicon = uploadUrl("favicon", await getSetting("favicon"));
  return {
    title: { default: siteName, template: `%s — ${siteName}` },
    icons: favicon ? { icon: favicon } : undefined,
  };
}

export const dynamic = "force-dynamic";

/** Shell shared by the public/member site and the staff panels; each group adds its own header. */
export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="en">
      <head>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" />
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
        <link rel="stylesheet" href="/style.css" />
        <link rel="stylesheet" href="/member.css" />
      </head>
      <body>
        {children}
        <Script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" strategy="afterInteractive" />
      </body>
    </html>
  );
}
