import "server-only";
import { cookies } from "next/headers";

/** One-time messages shown on the next page (replaces PHP setFlash/renderFlash). */
export type FlashType = "success" | "info" | "warning" | "danger";
export type Flash = { type: FlashType; message: string };

const FLASH_COOKIE = "tunedik_flash";

/** Call from a server action before redirect(). */
export async function setFlash(type: FlashType, message: string): Promise<void> {
  (await cookies()).set(FLASH_COOKIE, encodeURIComponent(JSON.stringify({ type, message })), {
    path: "/",
    maxAge: 60,
    sameSite: "lax",
  });
}

/** Read during render; the <FlashMessage> client component clears it after showing. */
export async function peekFlash(): Promise<Flash | null> {
  const raw = (await cookies()).get(FLASH_COOKIE)?.value;
  if (!raw) return null;
  try {
    return JSON.parse(decodeURIComponent(raw)) as Flash;
  } catch {
    return null;
  }
}
