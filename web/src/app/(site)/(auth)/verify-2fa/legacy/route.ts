import { NextResponse } from "next/server";
import { finishLegacy2fa, getUserById } from "@/lib/auth";
import { readPending2fa } from "@/lib/session";

/** Users flagged for the retired email-2FA are let through and 2FA is switched off, as on the PHP site. */
export async function GET(req: Request) {
  const uid = await readPending2fa();
  const user = uid ? await getUserById(uid) : null;
  if (!user || !user.isActive || user.totpSecret) return NextResponse.redirect(new URL("/login", req.url));
  const to = await finishLegacy2fa(user);
  return NextResponse.redirect(new URL(to, req.url));
}
