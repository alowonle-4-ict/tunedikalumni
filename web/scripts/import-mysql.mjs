// Copies the live MySQL data (a phpMyAdmin JSON export) into the Postgres database in DATABASE_URL.
//
//   DATABASE_URL=... node scripts/import-mysql.mjs <export.json> --tz=+01:00 [--replace]
//
// --tz      the UTC offset phpMyAdmin used when it printed TIMESTAMP columns (SELECT TIMEDIFF(NOW(), UTC_TIMESTAMP())).
//           DATETIME columns (event dates, election dates…) are wall-clock values and are copied unchanged.
// --replace empties every table first (needed because the new database already has default settings).
//
// Column types come from the target database, so the script follows the schema without a hand-made list.
// Tables are loaded parents-first, and identity counters are moved past the copied ids.
import { readFileSync } from "node:fs";

const args = process.argv.slice(2);
const file = args.find((a) => !a.startsWith("--"));
const tz = (args.find((a) => a.startsWith("--tz=")) ?? "--tz=+00:00").slice(5);
const replace = args.includes("--replace");
const url = process.env.DATABASE_URL;
if (!file || !url || !/^[+-]\d{2}:\d{2}$/.test(tz)) {
  console.error("Usage: DATABASE_URL=... node scripts/import-mysql.mjs <export.json> --tz=+01:00 [--replace]");
  process.exit(1);
}

// ── connection (Neon or local PGlite) ──────────────────────────
let query, close;
if (url.startsWith("pglite:")) {
  const { PGlite } = await import("@electric-sql/pglite");
  const db = new PGlite(url.slice(7));
  query = (text, params) => db.query(text, params);
  close = () => db.close();
} else {
  const { Pool } = await import("@neondatabase/serverless");
  const pool = new Pool({ connectionString: url });
  const client = await pool.connect();
  query = (text, params) => client.query(text, params);
  close = async () => {
    client.release();
    await pool.end();
  };
}

// ── read the export ────────────────────────────────────────────
const dump = JSON.parse(readFileSync(file, "utf8").replace(/^﻿/, ""));
const source = new Map(dump.filter((x) => x.type === "table").map((t) => [t.name, t.data ?? []]));
console.log(`Export: ${source.size} tables, ${[...source.values()].reduce((a, r) => a + r.length, 0)} rows`);

// ── target schema ──────────────────────────────────────────────
const cols = (await query(
  `SELECT table_name, column_name, data_type, is_nullable FROM information_schema.columns
   WHERE table_schema = 'public' AND table_name <> '_app_migrations' ORDER BY table_name, ordinal_position`,
)).rows;
const tables = new Map();
for (const c of cols) {
  if (!tables.has(c.table_name)) tables.set(c.table_name, []);
  tables.get(c.table_name).push(c);
}
const fks = (await query(
  `SELECT tc.table_name AS child, ccu.table_name AS parent FROM information_schema.table_constraints tc
   JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name
   WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_schema = 'public'`,
)).rows;

// parents first (self-references such as forum_posts.quote_post_id are ignored here)
const order = [];
const seen = new Set();
const visit = (t) => {
  if (seen.has(t)) return;
  seen.add(t);
  for (const f of fks) if (f.child === t && f.parent !== t) visit(f.parent);
  order.push(t);
};
[...tables.keys()].sort().forEach(visit);

const missing = [...source.keys()].filter((t) => !tables.has(t));
if (missing.length) console.warn(`Not in the new schema (skipped): ${missing.join(", ")}`);

// ── value conversion ───────────────────────────────────────────
const convert = (v, c) => {
  if (v === null || v === undefined) return null;
  const s = String(v);
  switch (c.data_type) {
    case "boolean":
      return s === "1" || s.toLowerCase() === "true";
    case "date":
      return s.startsWith("0000-00-00") ? null : s.slice(0, 10);
    case "timestamp with time zone":
      if (s.startsWith("0000-00-00")) return null;
      return `${s.replace(" ", "T")}${tz}`;
    case "timestamp without time zone":
      return s.startsWith("0000-00-00") ? null : s;
    case "integer":
    case "smallint":
    case "bigint":
      return s === "" ? null : Number(s);
    case "USER-DEFINED": // enums: MySQL allows '' for an invalid enum value
      return s === "" ? null : s;
    default:
      return s;
  }
};

// ── load ───────────────────────────────────────────────────────
await query("BEGIN");
try {
  if (replace) await query(`TRUNCATE ${order.map((t) => `"${t}"`).join(", ")} RESTART IDENTITY CASCADE`);
  for (const t of order) {
    const rows = source.get(t);
    if (!rows?.length) continue;
    const target = tables.get(t);
    const names = new Set(target.map((c) => c.column_name));
    const extra = Object.keys(rows[0]).filter((k) => !names.has(k));
    if (extra.length) console.warn(`  ${t}: ignoring columns not in the new schema: ${extra.join(", ")}`);
    const use = target.filter((c) => c.column_name in rows[0]);
    const colList = use.map((c) => `"${c.column_name}"`).join(", ");
    const hasId = use.some((c) => c.column_name === "id");
    // self-referencing rows (quotes) must come after the rows they point to
    const sorted = hasId ? [...rows].sort((a, b) => Number(a.id) - Number(b.id)) : rows;
    for (let i = 0; i < sorted.length; i += 200) {
      const batch = sorted.slice(i, i + 200);
      const params = [];
      const values = batch.map((r) => `(${use.map((c) => (params.push(convert(r[c.column_name], c)), `$${params.length}`)).join(", ")})`);
      await query(`INSERT INTO "${t}" (${colList}) ${hasId ? "OVERRIDING SYSTEM VALUE " : ""}VALUES ${values.join(", ")}`, params);
    }
    if (hasId) await query(`SELECT setval(pg_get_serial_sequence('"${t}"', 'id'), GREATEST((SELECT max(id) FROM "${t}"), 1))`);
    console.log(`  ${t}: ${rows.length}`);
  }
  await query("COMMIT");
} catch (e) {
  await query("ROLLBACK");
  console.error("Import failed, nothing was changed:", e.message);
  await close();
  process.exit(1);
}

// ── check ──────────────────────────────────────────────────────
let bad = 0;
for (const [t, rows] of source) {
  if (!tables.has(t)) continue;
  const n = (await query(`SELECT count(*)::int AS n FROM "${t}"`)).rows[0].n;
  if (n !== rows.length) {
    bad++;
    console.warn(`  count mismatch in ${t}: export ${rows.length}, database ${n}`);
  }
}
console.log(bad ? `Done with ${bad} mismatched table(s).` : "Done. Every table's row count matches the export.");
await close();
