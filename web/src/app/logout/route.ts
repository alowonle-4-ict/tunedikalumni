import { NextResponse } from "next/server";
import { readSession, destroySession } from "@/lib/session";
import { auditLog } from "@/lib/security";

export async function GET(req: Request) {
  const s = await readSession();
  if (s) await auditLog("logout", "User logged out", s.uid);
  await destroySession();
  return NextResponse.redirect(new URL("/login", req.url));
}
