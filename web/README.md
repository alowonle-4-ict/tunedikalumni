# TUNEDIK Alumni — Vercel app

Next.js rebuild of the PHP site in the repository root, deployed on Vercel.
The PHP site stays live on Namecheap until cut-over (phase 6 of the rebuild plan).

## Stack

- Next.js (App Router, server actions), Bootstrap 5 styling copied from the PHP site
- Neon Postgres via Drizzle ORM — `src/db/schema.ts` mirrors the 31 live MySQL tables, same names
- Signed httpOnly cookie sessions (`src/lib/session.ts`); bcrypt passwords compatible with PHP `$2y$` hashes
- TOTP 2FA compatible with secrets already stored by the PHP site
- Nodemailer over the existing SMTP account; Vercel Blob for uploads (phase 2+)

## Phase 1 (this folder today)

Login (email, or phone for bulk-imported accounts), registration with honeypot / rate limit / optional reCAPTCHA,
email verification, forgot/reset password, authenticator-app 2FA, forced first-login setup, logout,
role guards for member / financial secretary / NEC member / admin, shared header, sidebar and footer.
Old `/pages/*.php` URLs redirect to the new routes.

## Run locally without a Neon account

```bash
npm install
npx drizzle-kit generate   # only after schema changes
node scripts/local-db.mjs  # embedded Postgres + test accounts in .local-test-accounts.txt
# .env.local: DATABASE_URL=pglite:./.pglite, SESSION_SECRET=<32+ random chars>, APP_URL=http://localhost:3000
npm run build && npm start
```

## Environment variables (Vercel)

See `.env.example`. `DATABASE_URL` and `BLOB_READ_WRITE_TOKEN` are added automatically when Neon and Blob are
connected to the Vercel project. `SESSION_SECRET` must be set by hand. SMTP / Paystack / reCAPTCHA values move
here from the `settings` table; until then the app falls back to the table.

## Database

`drizzle/0000_init.sql` creates every table. Apply it to Neon with `npm run db:push` (with `DATABASE_URL` set).
