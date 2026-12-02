import "server-only";
import { Pool } from "@neondatabase/serverless";
import { drizzle as drizzleNeon } from "drizzle-orm/neon-serverless";
import * as schema from "./schema";

/**
 * Production / preview: Neon Postgres over WebSockets (supports transactions).
 * Local testing without a Neon account: set DATABASE_URL=pglite:./.pglite
 * to use an embedded Postgres (see scripts/local-db.ts).
 */
type DB = ReturnType<typeof drizzleNeon<typeof schema>>;

declare global {
  // eslint-disable-next-line no-var
  var __tunedikDb: Promise<DB> | undefined;
}

async function create(): Promise<DB> {
  const url = process.env.DATABASE_URL;
  if (!url) throw new Error("DATABASE_URL is not set");
  if (url.startsWith("pglite:")) {
    const { PGlite } = await import("@electric-sql/pglite");
    const { drizzle } = await import("drizzle-orm/pglite");
    const client = new PGlite(url.slice("pglite:".length));
    return drizzle(client, { schema }) as unknown as DB;
  }
  return drizzleNeon({ client: new Pool({ connectionString: url }), schema });
}

export function getDb(): Promise<DB> {
  globalThis.__tunedikDb ??= create();
  return globalThis.__tunedikDb;
}

export { schema };
