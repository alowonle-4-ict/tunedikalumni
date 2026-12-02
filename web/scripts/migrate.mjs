// Applies drizzle/*.sql migrations to the database in DATABASE_URL, once each.
// Runs on every Vercel build (see "build" in package.json), so the Neon tables
// are created and kept up to date without anyone handling the connection string.
import { readdirSync, readFileSync } from "node:fs";
import { Pool } from "@neondatabase/serverless";

const url = process.env.DATABASE_URL;
if (!url) {
  console.warn("[migrate] DATABASE_URL not set; skipping migrations.");
  process.exit(0);
}
if (url.startsWith("pglite:")) {
  console.log("[migrate] local PGlite database; use scripts/local-db.mjs instead.");
  process.exit(0);
}

// Non-secret defaults so the site renders before the live data is copied over.
const DEFAULT_SETTINGS = {
  site_name: "TUNEDIK Alumni Management System",
  site_email: "info@tunedik.org",
  site_address: "Nigeria",
  logo: "a522e45267f8009f50a7a2c08a6eda26.png",
  favicon: "6fd785736d56e8bc8a8411d1e8d3121e.png",
  registration_fee: "5000",
  require_email_verification: "0",
};

const pool = new Pool({ connectionString: url });
const client = await pool.connect();
try {
  await client.query(
    `CREATE TABLE IF NOT EXISTS _app_migrations (name text PRIMARY KEY, applied_at timestamptz NOT NULL DEFAULT now())`,
  );
  const done = new Set((await client.query("SELECT name FROM _app_migrations")).rows.map((r) => r.name));
  const files = readdirSync("./drizzle").filter((f) => f.endsWith(".sql")).sort();
  for (const file of files) {
    if (done.has(file)) continue;
    const statements = readFileSync(`./drizzle/${file}`, "utf8")
      .split("--> statement-breakpoint")
      .map((s) => s.trim())
      .filter(Boolean);
    await client.query("BEGIN");
    try {
      for (const s of statements) await client.query(s);
      await client.query("INSERT INTO _app_migrations (name) VALUES ($1)", [file]);
      await client.query("COMMIT");
      console.log(`[migrate] applied ${file} (${statements.length} statements)`);
    } catch (e) {
      await client.query("ROLLBACK");
      throw e;
    }
  }
  for (const [k, v] of Object.entries(DEFAULT_SETTINGS)) {
    await client.query(
      "INSERT INTO settings (setting_key, setting_value) VALUES ($1, $2) ON CONFLICT (setting_key) DO NOTHING",
      [k, v],
    );
  }
  const { rows } = await client.query(
    "SELECT count(*)::int AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name <> '_app_migrations'",
  );
  console.log(`[migrate] database has ${rows[0].n} app tables`);
} finally {
  client.release();
  await pool.end();
}
