// Creates a local embedded Postgres (PGlite) with the schema and test accounts,
// so the app can be tried without a Neon account.
//   node scripts/local-db.mjs        then   DATABASE_URL=pglite:./.pglite npm run dev
// Test accounts are written to .local-test-accounts.txt (git-ignored).
import { PGlite } from "@electric-sql/pglite";
import { readFileSync, writeFileSync, rmSync, existsSync } from "node:fs";
import { randomBytes } from "node:crypto";
import bcrypt from "bcryptjs";

const DIR = "./.pglite";
if (existsSync(DIR)) rmSync(DIR, { recursive: true, force: true });
const db = new PGlite(DIR);

const sql = readFileSync("./drizzle/0000_init.sql", "utf8").split("--> statement-breakpoint");
for (const stmt of sql) if (stmt.trim()) await db.exec(stmt);

const settings = {
  site_name: "TUNEDIK Alumni Management System",
  site_email: "info@tunedik.org",
  site_phone: "+2348000000000",
  site_address: "Nigeria",
  logo: "a522e45267f8009f50a7a2c08a6eda26.png",
  favicon: "6fd785736d56e8bc8a8411d1e8d3121e.png",
  registration_fee: "5000",
  require_email_verification: "0",
  dues_monthly: "1000",
  bank_name: "Test Bank",
  account_number: "0123456789",
  account_name: "TUNEDIK Alumni (test)",
  enable_offline_payment: "1",
  constitution_pdf: "87bcf7ab747eb395a780a5e85e5fbb99.pdf",
};
for (const [k, v] of Object.entries(settings)) {
  await db.query("INSERT INTO settings (setting_key, setting_value) VALUES ($1, $2)", [k, v]);
}

const pw = () => randomBytes(6).toString("base64url");
// PHP writes $2y$ hashes — store them that way to prove old passwords still work.
const phpHash = async (p) => (await bcrypt.hash(p, 10)).replace(/^\$2b\$/, "$2y$");
const totpSecret = "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP";

const accounts = [
  { first: "Ada", last: "Admin", email: "admin@test.local", role: "admin", password: pw() },
  { first: "Femi", last: "Finance", email: "finance@test.local", role: "financial_secretary", password: pw() },
  { first: "Ngozi", last: "Nec", email: "nec@test.local", role: "nec_member", password: pw() },
  { first: "Musa", last: "Member", email: "member@test.local", role: "member", password: pw() },
  { first: "Tolu", last: "Twofactor", email: "2fa@test.local", role: "member", password: pw(), totp: true },
  { first: "Bayo", last: "Bulk", email: null, phone: "08030000001", role: "member", password: "12345678", mustChange: true },
  { first: "Amaka", last: "Active", email: "active@test.local", role: "member", password: pw(), activeMember: true },
  { first: "Sade", last: "Suspended", email: "suspended@test.local", role: "member", password: pw(), suspended: true },
];
for (const a of accounts) {
  await db.query(
    `INSERT INTO users (first_name, last_name, email, phone, password, role, must_change_password, two_fa_enabled, totp_secret, is_active, suspension_reason, terms_accepted)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,true)`,
    [a.first, a.last, a.email, a.phone ?? null, await phpHash(a.password), a.role, !!a.mustChange, !!a.totp, a.totp ? totpSecret : null, !a.suspended, a.suspended ? "Test suspension" : null],
  );
}
await db.query(`INSERT INTO memberships (user_id, membership_id, location_code, serial_number, status) SELECT id, '08/TUN/OTH/0001', 'OTH', 1, 'pending' FROM users WHERE phone='08030000001'`);
await db.query(`INSERT INTO membership_serials (location_code, last_serial) VALUES ('OTH', 1), ('LAG', 7)`);
await db.query(`UPDATE users SET state='Lagos', department='Computer Science', graduation_year=2012, phone='08031112222', current_job_role='Engineer', date_of_birth = (CURRENT_DATE - INTERVAL '30 years')::date WHERE email='active@test.local'`);
await db.query(`INSERT INTO memberships (user_id, membership_id, location_code, serial_number, status, membership_start_date, membership_expiry_date) SELECT id, '08/TUN/LAG/0007', 'LAG', 7, 'active', CURRENT_DATE - 20, CURRENT_DATE + 20 FROM users WHERE email='active@test.local'`);
await db.query(`INSERT INTO payments (user_id, amount, method, payment_type, status, reference, approved_at) SELECT id, 5000, 'paystack', 'registration', 'success', 'TUN-LOCALTEST0001-1', now() FROM users WHERE email='active@test.local'`);
await db.query(`INSERT INTO payments (user_id, amount, method, payment_type, status, reference) SELECT id, 5000, 'offline', 'registration', 'pending', 'TUN-LOCALPENDING01-1' FROM users WHERE email='member@test.local'`);
await db.query(`INSERT INTO payments (user_id, amount, method, payment_type, status, reference) SELECT id, 5000, 'offline', 'registration', 'pending', 'TUN-LOCALPENDING02-1' FROM users WHERE email='nec@test.local'`);
await db.query(`INSERT INTO notifications (user_id, title, message, type) SELECT id, 'Welcome to the new site', 'This is a test notification.', 'info' FROM users WHERE email='active@test.local'`);

// Phase 4 sample community data: an announcement, events, a committee, a forum topic and a campaign.
const uid = async (email) => (await db.query("SELECT id FROM users WHERE email=$1", [email])).rows[0].id;
const adminId = await uid("admin@test.local");
const activeId = await uid("active@test.local");
const memberId = await uid("member@test.local");
await db.query(`INSERT INTO announcements (title, body, priority, created_by) VALUES
  ('Annual General Meeting', 'The AGM holds on the last Saturday of the month.
All members are encouraged to attend.', 'important', $1),
  ('Website moved', 'Our portal now runs on a new platform.', 'normal', $1)`, [adminId]);
await db.query(`INSERT INTO events (title, description, location, event_date, is_rsvp, max_rsvp, status, created_by) VALUES
  ('Alumni Homecoming', 'Reunion dinner for all sets.', 'School Hall, Lagos', now() + interval '20 days', true, 2, 'upcoming', $1),
  ('Career Webinar', 'Online talk on careers in tech.', 'Zoom', now() - interval '10 days', false, null, 'past', $1)`, [adminId]);
const { rows: [cm] } = await db.query(`INSERT INTO committees (name, purpose, start_date, status, created_by) VALUES ('Homecoming Planning', 'Plan the homecoming event.', CURRENT_DATE - 45, 'active', $1) RETURNING id`, [adminId]);
await db.query(`INSERT INTO committee_members (committee_id, user_id, role, joined_at) VALUES ($1, $2, 'chair', CURRENT_DATE - 40), ($1, $3, 'member', CURRENT_DATE - 40)`, [cm.id, activeId, adminId]);
const { rows: [fc] } = await db.query(`INSERT INTO forum_categories (name, description, slug, icon, display_order, created_by) VALUES ('General Discussion', 'Anything alumni-related', 'general-discussion', 'bi-chat-dots-fill', 0, $1) RETURNING id`, [adminId]);
const { rows: [ft] } = await db.query(`INSERT INTO forum_topics (category_id, user_id, title, slug, last_post_user_id) VALUES ($1, $2, 'Welcome to the new forum', 'welcome-to-the-new-forum', $2) RETURNING id`, [fc.id, adminId]);
await db.query(`INSERT INTO forum_posts (topic_id, user_id, body) VALUES ($1, $2, 'Say hello here! See https://tunedikalumni.org for news.')`, [ft.id, adminId]);
const { rows: [dc] } = await db.query(`INSERT INTO donation_campaigns (title, description, target_amount, beneficiary_name, slug, deadline, status, created_by) VALUES ('Library Renovation', 'Help us renovate the school library.', 500000, 'School library', 'a1b2c3d4e5f6', CURRENT_DATE + 30, 'active', $1) RETURNING id`, [adminId]);
await db.query(`INSERT INTO donation_payments (campaign_id, donor_name, donor_email, amount, reference, method, status, message) VALUES ($1, 'Kemi Donor', 'kemi@test.local', 20000, 'MANUAL-DON-SEED-1', 'manual', 'success', 'Good luck!')`, [dc.id]);
void memberId;

// Phase 5 sample data: two more active members (loan guarantors), nominations on, and one
// election position in each stage. Times are Lagos wall-clock (UTC+1), stored without a zone.
const financeId = await uid("finance@test.local");
const necId = await uid("nec@test.local");
await db.query(`INSERT INTO memberships (user_id, membership_id, location_code, serial_number, status, membership_start_date, membership_expiry_date) VALUES
  ($1, '08/TUN/LAG/0008', 'LAG', 8, 'active', CURRENT_DATE - 10, CURRENT_DATE + 30),
  ($2, '08/TUN/LAG/0009', 'LAG', 9, 'active', CURRENT_DATE - 10, CURRENT_DATE + 200)`, [financeId, necId]);
await db.query(`INSERT INTO settings (setting_key, setting_value) VALUES ('allow_member_nominations', '1')
  ON CONFLICT (setting_key) DO UPDATE SET setting_value = '1'`);
const lagosNow = "(now() at time zone 'UTC' + interval '1 hour')";
const pos = async (title, a1, a2, v1, v2, published) =>
  (await db.query(`INSERT INTO election_positions (title, description, application_start, application_end, voting_start, voting_end, candidates_published, created_by)
    VALUES ($1, 'Sample position', ${lagosNow} + $2::interval, ${lagosNow} + $3::interval, ${lagosNow} + $4::interval, ${lagosNow} + $5::interval, $6, $7) RETURNING id`,
    [title, a1, a2, v1, v2, published, necId])).rows[0].id;
await pos("Secretary General", "-1 day", "5 days", "7 days", "8 days", false);
const voting = await pos("National President", "-10 days", "-5 days", "-1 day", "3 days", true);
const ended = await pos("Treasurer", "-20 days", "-15 days", "-10 days", "-2 days", true);
const app = async (user, position, status) =>
  (await db.query(`INSERT INTO election_applications (user_id, position_id, manifesto, status) VALUES ($1, $2, 'I will serve with integrity.', $3) RETURNING id`, [user, position, status])).rows[0].id;
await app(financeId, voting, "approved");
await app(necId, voting, "approved");
const t1 = await app(adminId, ended, "approved");
await app(memberId, ended, "approved");
await db.query(`INSERT INTO election_votes (voter_id, position_id, application_id) VALUES ($1, $2, $3), ($4, $2, $3)`, [financeId, ended, t1, necId]);

writeFileSync(
  ".local-test-accounts.txt",
  accounts.map((a) => `${a.role.padEnd(20)} ${(a.email ?? a.phone).padEnd(24)} ${a.password}${a.totp ? `  (TOTP secret ${totpSecret})` : ""}${a.suspended ? "  (suspended)" : ""}`).join("\n") + "\n",
);
const { rows } = await db.query("SELECT count(*)::int AS n FROM information_schema.tables WHERE table_schema='public'");
console.log(`Local DB ready: ${rows[0].n} tables, ${accounts.length} test accounts -> .local-test-accounts.txt`);
await db.close();
