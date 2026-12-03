// Moves the old site's uploaded files (public_html/assets/uploads, downloaded and unzipped)
// into Vercel Blob, and points the database at the copies.
//
//   DATABASE_URL=... BLOB_READ_WRITE_TOKEN=... node scripts/import-uploads.mjs <uploads-folder>
//
// Without BLOB_READ_WRITE_TOKEN the files go to ./.uploads instead (for a local test run).
// Each database value that is still a bare PHP filename becomes "blob:<folder>/<filename>".
// Files already shipped in public/uploads (logo, favicon, constitution) are left as they are.
// Safe to run again: values that were already moved are skipped.
import { existsSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
import path from "node:path";

const dir = process.argv[2];
const url = process.env.DATABASE_URL;
if (!dir || !url) {
  console.error("Usage: DATABASE_URL=... [BLOB_READ_WRITE_TOKEN=...] node scripts/import-uploads.mjs <uploads-folder>");
  process.exit(1);
}
const useBlob = !!process.env.BLOB_READ_WRITE_TOKEN;
const { put } = useBlob ? await import("@vercel/blob") : { put: null };

let query, close;
if (url.startsWith("pglite:")) {
  const { PGlite } = await import("@electric-sql/pglite");
  const db = new PGlite(url.slice(7));
  query = (t, p) => db.query(t, p);
  close = () => db.close();
} else {
  const { Pool } = await import("@neondatabase/serverless");
  const pool = new Pool({ connectionString: url });
  query = (t, p) => pool.query(t, p);
  close = () => pool.end();
}

const MIME = { jpg: "image/jpeg", jpeg: "image/jpeg", png: "image/png", gif: "image/gif", webp: "image/webp", pdf: "application/pdf" };
// [table, key column, value column, old folder, new folder]
const COLUMNS = [
  ["users", "id", "profile_picture", "avatars", "avatars"],
  ["users", "id", "signature_file", "member_signatures", "member_signatures"],
  ["payments", "id", "receipt_file", "receipts", "receipts"],
  ["loan_repayments", "id", "receipt_file", "receipts", "loan_receipts"], // own folder so /files can check the borrower
  ["committee_reports", "id", "filename", "committee_reports", "committee_reports"],
];
const SETTINGS = [
  ["president_signature", "signatures"],
  ["logo", "logo"],
  ["favicon", "favicon"],
  ["constitution_pdf", "constitution"],
];

const isBare = (v) => v && !/^(blob:|local:|https?:\/\/)/.test(v) && !v.includes("/") && !v.includes("\\");
let moved = 0, missing = 0, skipped = 0;

async function store(oldFolder, newFolder, name) {
  const src = path.join(dir, oldFolder, name);
  if (!existsSync(src)) return null;
  const buf = readFileSync(src);
  const pathname = `${newFolder}/${name}`;
  if (useBlob) {
    const ext = name.split(".").pop().toLowerCase();
    const blob = await put(pathname, buf, { access: "private", contentType: MIME[ext] ?? "application/octet-stream", addRandomSuffix: false, allowOverwrite: true });
    return `blob:${blob.pathname}`;
  }
  mkdirSync(path.join(".uploads", newFolder), { recursive: true });
  writeFileSync(path.join(".uploads", pathname), buf);
  return `local:${pathname}`;
}

for (const [table, key, col, oldFolder, newFolder] of COLUMNS) {
  const rows = (await query(`SELECT "${key}" AS k, "${col}" AS v FROM "${table}" WHERE "${col}" IS NOT NULL AND "${col}" <> ''`)).rows;
  let n = 0;
  for (const r of rows) {
    if (!isBare(r.v)) { skipped++; continue; }
    const value = await store(oldFolder, newFolder, r.v);
    if (!value) { missing++; console.warn(`  missing file: ${oldFolder}/${r.v} (${table} #${r.k})`); continue; }
    await query(`UPDATE "${table}" SET "${col}" = $1 WHERE "${key}" = $2`, [value, r.k]);
    n++; moved++;
  }
  console.log(`${table}.${col}: ${n} moved of ${rows.length}`);
}

for (const [k, folder] of SETTINGS) {
  const row = (await query(`SELECT setting_value AS v FROM settings WHERE setting_key = $1`, [k])).rows[0];
  if (!row || !isBare(row.v)) continue;
  if (existsSync(path.join("public", "uploads", folder, row.v))) { console.log(`settings.${k}: already in public/uploads`); continue; }
  const value = await store(folder, folder, row.v);
  if (!value) { missing++; console.warn(`  missing file: ${folder}/${row.v} (setting ${k})`); continue; }
  await query(`UPDATE settings SET setting_value = $1 WHERE setting_key = $2`, [value, k]);
  moved++;
  console.log(`settings.${k}: moved`);
}

console.log(`Done: ${moved} moved, ${missing} missing, ${skipped} already moved.`);
await close();
