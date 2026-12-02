import "server-only";
import { randomBytes } from "node:crypto";
import { mkdir, readFile, unlink, writeFile } from "node:fs/promises";
import path from "node:path";
import { del, get, put } from "@vercel/blob";

/**
 * Uploaded files. On Vercel they go to Vercel Blob; locally (no BLOB_READ_WRITE_TOKEN)
 * they go to ./.uploads. What gets stored in the database:
 *   blob:<pathname>     file in the (private) Blob store — served by /files, which decides who may see it
 *   https://…           an external URL — shown directly
 *   local:<pathname>    local development file — served by /files
 *   <bare filename>     file still on the old PHP server (until the phase 6 migration copies it)
 */

const LOCAL_DIR = path.join(process.cwd(), ".uploads");
/** On Vercel the connected store sets BLOB_STORE_ID (auth via Vercel OIDC); a token also works. */
export const useBlob = () => !!(process.env.BLOB_STORE_ID || process.env.BLOB_READ_WRITE_TOKEN);

const MIME_EXT: Record<string, string> = {
  "image/jpeg": "jpg",
  "image/png": "png",
  "image/gif": "gif",
  "image/webp": "webp",
  "application/pdf": "pdf",
};

/** Detect the real type from the file's first bytes (does not trust the browser's label). */
export function sniffMime(buf: Buffer): string | null {
  if (buf.length >= 3 && buf[0] === 0xff && buf[1] === 0xd8 && buf[2] === 0xff) return "image/jpeg";
  if (buf.length >= 8 && buf.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))) return "image/png";
  if (buf.length >= 6 && /^GIF8[79]a$/.test(buf.subarray(0, 6).toString("latin1"))) return "image/gif";
  if (buf.length >= 12 && buf.subarray(0, 4).toString("latin1") === "RIFF" && buf.subarray(8, 12).toString("latin1") === "WEBP") return "image/webp";
  if (buf.length >= 5 && buf.subarray(0, 5).toString("latin1") === "%PDF-") return "application/pdf";
  return null;
}

export type SaveResult = { ok: true; value: string } | { ok: false; error: string };

export async function saveUpload(
  folder: "avatars" | "receipts" | "member_signatures" | "loan_receipts" | "committee_reports" | "events" | "logo" | "favicon" | "signatures" | "constitution",
  file: File | null,
  opts: { allowed: string[]; maxBytes: number; private: boolean; label: string },
): Promise<SaveResult> {
  if (!file || file.size === 0) return { ok: false, error: "No file selected." };
  if (file.size > opts.maxBytes) return { ok: false, error: `File too large (max ${Math.round(opts.maxBytes / 1048576)} MB).` };
  const buf = Buffer.from(await file.arrayBuffer());
  const mime = sniffMime(buf);
  if (!mime || !opts.allowed.includes(mime)) return { ok: false, error: `Invalid file type. Allowed: ${opts.label}.` };

  const pathname = `${folder}/${randomBytes(16).toString("hex")}.${MIME_EXT[mime]}`;
  if (useBlob()) {
    // The store is private; /files serves photos and logos to everyone and checks permission for the rest.
    const blob = await put(pathname, buf, { access: "private", contentType: mime, addRandomSuffix: false });
    return { ok: true, value: `blob:${blob.pathname}` };
  }
  await mkdir(path.join(LOCAL_DIR, folder), { recursive: true });
  await writeFile(path.join(LOCAL_DIR, pathname), buf);
  return { ok: true, value: `local:${pathname}` };
}

/** Best-effort removal of a file we stored (old PHP filenames are left alone). */
export async function deleteUpload(value: string | null | undefined): Promise<void> {
  if (!value) return;
  try {
    if (value.startsWith("blob:")) await del(value.slice(5));
    else if (/^https:\/\/.+\.blob\.vercel-storage\.com\//.test(value)) await del(value);
    else if (value.startsWith("local:")) await unlink(path.join(LOCAL_DIR, safePath(value.slice(6))));
  } catch (e) {
    console.warn("[storage] delete failed:", e instanceof Error ? e.message : e);
  }
}

function safePath(p: string): string {
  const norm = path.posix.normalize(p).replace(/^(\.\.(\/|$))+/, "");
  if (norm.startsWith("/") || norm.includes("..")) throw new Error("bad path");
  return norm;
}

/** Reads a stored private/local file for the /files route. */
export async function readUpload(value: string): Promise<{ body: ReadableStream | Buffer; contentType: string } | null> {
  if (value.startsWith("blob:")) {
    const res = await get(value.slice(5), { access: "private" });
    if (!res || res.statusCode !== 200) return null;
    return { body: res.stream, contentType: res.blob.contentType || "application/octet-stream" };
  }
  if (value.startsWith("local:")) {
    const p = safePath(value.slice(6));
    try {
      const buf = await readFile(path.join(LOCAL_DIR, p));
      return { body: buf, contentType: sniffMime(buf) ?? "application/octet-stream" };
    } catch {
      return null;
    }
  }
  return null;
}

/** Largest file a form may upload (Vercel caps request bodies at 4.5 MB). */
export const MAX_UPLOAD_BYTES = 4 * 1024 * 1024;

export const IMAGE_TYPES = ["image/jpeg", "image/png", "image/gif", "image/webp"];
export const RECEIPT_TYPES = ["image/jpeg", "image/png", "image/gif", "application/pdf"];
