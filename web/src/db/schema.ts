/**
 * TUNEDIK database schema — Postgres port of the live MySQL database
 * (structure read from tunedikalumni.org on 2026-12-02: 31 tables).
 *
 * Table and column names match MySQL exactly so data can be copied 1:1.
 * Type mapping: INT AUTO_INCREMENT -> identity, TINYINT(1) -> boolean,
 * YEAR -> smallint, DECIMAL -> numeric, ENUM -> pg enum,
 * TIMESTAMP -> timestamptz, DATETIME -> timestamp (local time, no zone).
 */
import {
  pgTable,
  pgEnum,
  integer,
  varchar,
  text,
  boolean,
  smallint,
  numeric,
  date,
  timestamp,
  uniqueIndex,
  index,
  type AnyPgColumn,
} from "drizzle-orm/pg-core";

// ── helpers ────────────────────────────────────────────────────
const id = () => integer("id").primaryKey().generatedByDefaultAsIdentity();
const ts = (name: string) => timestamp(name, { withTimezone: true, mode: "date" });
const dt = (name: string) => timestamp(name, { withTimezone: false, mode: "date" });
const createdAt = () => ts("created_at").notNull().defaultNow();
const updatedAt = () =>
  ts("updated_at").notNull().defaultNow().$onUpdate(() => new Date());
const money = (name: string, precision = 12) => numeric(name, { precision, scale: 2 });

// ── enums ──────────────────────────────────────────────────────
export const userRole = pgEnum("user_role", ["member", "financial_secretary", "admin", "nec_member"]);
export const announcementPriority = pgEnum("announcement_priority", ["normal", "important", "urgent"]);
export const committeeStatus = pgEnum("committee_status", ["active", "completed", "dissolved"]);
export const committeeMemberRole = pgEnum("committee_member_role", ["chair", "member"]);
export const campaignStatus = pgEnum("campaign_status", ["active", "closed", "draft"]);
export const donationMethod = pgEnum("donation_method", ["paystack", "manual"]);
export const donationStatus = pgEnum("donation_status", ["pending", "success", "failed"]);
export const applicationStatus = pgEnum("application_status", ["pending", "approved", "rejected"]);
export const eventStatus = pgEnum("event_status", ["upcoming", "ongoing", "past", "cancelled"]);
export const loanStatus = pgEnum("loan_status", [
  "pending_guarantors",
  "pending_admin",
  "approved",
  "rejected",
  "active",
  "completed",
]);
export const guarantorStatus = pgEnum("guarantor_status", ["pending", "accepted", "rejected"]);
export const repaymentMethod = pgEnum("repayment_method", ["paystack", "offline", "admin"]);
export const repaymentStatus = pgEnum("repayment_status", ["pending", "confirmed"]);
export const membershipStatus = pgEnum("membership_status", ["pending", "active", "expired"]);
export const paymentMethod = pgEnum("payment_method", [
  "paystack",
  "offline",
  "bank_transfer",
  "cash",
  "cheque",
  "manual",
]);
export const paymentType = pgEnum("payment_type", ["registration", "dues"]);
export const duesPeriod = pgEnum("dues_period", ["monthly", "quarterly", "biannual", "annually"]);
export const paymentStatus = pgEnum("payment_status", ["pending", "success", "rejected", "failed"]);

// ── core ───────────────────────────────────────────────────────
export const settings = pgTable("settings", {
  id: id(),
  settingKey: varchar("setting_key", { length: 100 }).notNull().unique("uq_setting_key"),
  settingValue: text("setting_value"),
  createdAt: createdAt(),
  updatedAt: updatedAt(),
});

export const users = pgTable(
  "users",
  {
    id: id(),
    firstName: varchar("first_name", { length: 100 }).notNull(),
    lastName: varchar("last_name", { length: 100 }).notNull(),
    email: varchar("email", { length: 255 }),
    phone: varchar("phone", { length: 20 }),
    password: varchar("password", { length: 255 }).notNull(),
    passwordChangedAt: ts("password_changed_at"),
    mustChangePassword: boolean("must_change_password").notNull().default(false),
    state: varchar("state", { length: 100 }),
    country: varchar("country", { length: 100 }).notNull().default("Nigeria"),
    department: varchar("department", { length: 200 }),
    graduationYear: smallint("graduation_year"),
    matricNumber: varchar("matric_number", { length: 50 }),
    profilePicture: varchar("profile_picture", { length: 255 }),
    role: userRole("role").notNull().default("member"),
    isActive: boolean("is_active").notNull().default(true),
    isDemo: boolean("is_demo").notNull().default(false),
    emailVerified: boolean("email_verified").notNull().default(true),
    suspensionReason: varchar("suspension_reason", { length: 500 }),
    suspendedAt: ts("suspended_at"),
    suspendedBy: integer("suspended_by"),
    createdAt: createdAt(),
    updatedAt: updatedAt(),
    termsAccepted: boolean("terms_accepted").notNull().default(false),
    twoFaEnabled: boolean("two_fa_enabled").notNull().default(false),
    twoFaPending: boolean("two_fa_pending").notNull().default(false),
    currentJobRole: varchar("current_job_role", { length: 255 }),
    signatureFile: varchar("signature_file", { length: 255 }),
    dateOfBirth: date("date_of_birth"),
    nokName: varchar("nok_name", { length: 150 }),
    nokRelationship: varchar("nok_relationship", { length: 80 }),
    nokPhone: varchar("nok_phone", { length: 30 }),
    nokEmail: varchar("nok_email", { length: 150 }),
    nokAddress: text("nok_address"),
    totpSecret: varchar("totp_secret", { length: 64 }),
  },
  (t) => [uniqueIndex("uq_email").on(t.email), index("idx_users_phone").on(t.phone)],
);

export const auditLog = pgTable(
  "audit_log",
  {
    id: id(),
    userId: integer("user_id"),
    action: varchar("action", { length: 100 }).notNull(),
    description: text("description"),
    ipAddress: varchar("ip_address", { length: 45 }),
    createdAt: createdAt(),
  },
  (t) => [
    index("idx_audit_user").on(t.userId),
    index("idx_audit_action").on(t.action),
    index("idx_audit_created").on(t.createdAt),
  ],
);

export const loginAttempts = pgTable(
  "login_attempts",
  {
    id: id(),
    identifier: varchar("identifier", { length: 255 }).notNull(),
    attemptedAt: ts("attempted_at").notNull().defaultNow(),
  },
  (t) => [index("idx_identifier_time").on(t.identifier, t.attemptedAt)],
);

export const passwordResets = pgTable(
  "password_resets",
  {
    id: id(),
    email: varchar("email", { length: 255 }).notNull(),
    token: varchar("token", { length: 100 }).notNull().unique("password_resets_token"),
    expiresAt: dt("expires_at").notNull(),
    used: boolean("used").notNull().default(false),
    createdAt: createdAt(),
  },
  (t) => [index("idx_pr_email").on(t.email)],
);

export const emailVerifications = pgTable("email_verifications", {
  id: id(),
  userId: integer("user_id")
    .notNull()
    .unique("uq_ev_user")
    .references(() => users.id, { onDelete: "cascade" }),
  token: varchar("token", { length: 64 }).notNull().unique("uq_ev_token"),
  createdAt: createdAt(),
  expiresAt: ts("expires_at").notNull(),
});

export const twoFactorCodes = pgTable(
  "two_factor_codes",
  {
    id: id(),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    code: varchar("code", { length: 10 }).notNull(),
    expiresAt: dt("expires_at").notNull(),
    used: boolean("used").notNull().default(false),
    createdAt: createdAt(),
  },
  (t) => [index("idx_2fa_user").on(t.userId)],
);

export const notifications = pgTable(
  "notifications",
  {
    id: id(),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    type: varchar("type", { length: 50 }).notNull().default("info"),
    title: varchar("title", { length: 255 }).notNull(),
    message: text("message"),
    link: varchar("link", { length: 500 }),
    isRead: boolean("is_read").notNull().default(false),
    createdAt: createdAt(),
  },
  (t) => [index("idx_notif_unread").on(t.userId, t.isRead)],
);

// ── membership & payments ──────────────────────────────────────
export const membershipSerials = pgTable("membership_serials", {
  id: id(),
  locationCode: varchar("location_code", { length: 10 }).notNull().unique("uq_location_code"),
  lastSerial: integer("last_serial").notNull().default(0),
});

export const memberships = pgTable("memberships", {
  id: id(),
  userId: integer("user_id")
    .notNull()
    .unique("uq_membership_user")
    .references(() => users.id, { onDelete: "cascade" }),
  membershipId: varchar("membership_id", { length: 50 }).notNull().unique("uq_membership_id"),
  locationCode: varchar("location_code", { length: 10 }).notNull(),
  serialNumber: integer("serial_number").notNull(),
  status: membershipStatus("status").notNull().default("pending"),
  membershipStartDate: date("membership_start_date"),
  membershipExpiryDate: date("membership_expiry_date"),
  createdAt: createdAt(),
  updatedAt: updatedAt(),
});

export const payments = pgTable(
  "payments",
  {
    id: id(),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    amount: money("amount", 10).notNull(),
    method: paymentMethod("method").notNull(),
    paymentType: paymentType("payment_type").notNull().default("dues"),
    duesPeriod: duesPeriod("dues_period"),
    status: paymentStatus("status").notNull().default("pending"),
    reference: varchar("reference", { length: 255 }),
    paystackReference: varchar("paystack_reference", { length: 255 }),
    receiptFile: varchar("receipt_file", { length: 500 }),
    notes: text("notes"),
    approvedBy: integer("approved_by").references(() => users.id, { onDelete: "set null" }),
    approvedAt: ts("approved_at"),
    createdAt: createdAt(),
    updatedAt: updatedAt(),
  },
  (t) => [index("idx_pay_user").on(t.userId), index("idx_pay_approved_by").on(t.approvedBy)],
);

// ── community ──────────────────────────────────────────────────
export const announcements = pgTable(
  "announcements",
  {
    id: id(),
    title: varchar("title", { length: 255 }).notNull(),
    body: text("body").notNull(),
    priority: announcementPriority("priority").notNull().default("normal"),
    publishedAt: dt("published_at"),
    expiresAt: dt("expires_at"),
    createdBy: integer("created_by")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    createdAt: createdAt(),
  },
  (t) => [index("idx_ann_published").on(t.publishedAt)],
);

export const events = pgTable(
  "events",
  {
    id: id(),
    title: varchar("title", { length: 255 }).notNull(),
    description: text("description"),
    location: varchar("location", { length: 500 }),
    eventDate: dt("event_date").notNull(),
    endDate: dt("end_date"),
    image: varchar("image", { length: 500 }),
    isRsvp: boolean("is_rsvp").notNull().default(false),
    maxRsvp: integer("max_rsvp"),
    status: eventStatus("status").notNull().default("upcoming"),
    createdBy: integer("created_by")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    createdAt: createdAt(),
  },
  (t) => [index("idx_ev_date").on(t.eventDate), index("idx_ev_status").on(t.status)],
);

export const eventRsvps = pgTable(
  "event_rsvps",
  {
    id: id(),
    eventId: integer("event_id")
      .notNull()
      .references(() => events.id, { onDelete: "cascade" }),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    createdAt: createdAt(),
  },
  (t) => [uniqueIndex("uk_rsvp").on(t.eventId, t.userId)],
);

export const committees = pgTable("committees", {
  id: id(),
  name: varchar("name", { length: 255 }).notNull(),
  purpose: text("purpose"),
  startDate: date("start_date").notNull(),
  endDate: date("end_date"),
  status: committeeStatus("status").notNull().default("active"),
  createdBy: integer("created_by")
    .notNull()
    .references(() => users.id, { onDelete: "cascade" }),
  createdAt: createdAt(),
  updatedAt: updatedAt(),
});

export const committeeMembers = pgTable(
  "committee_members",
  {
    id: id(),
    committeeId: integer("committee_id")
      .notNull()
      .references(() => committees.id, { onDelete: "cascade" }),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    role: committeeMemberRole("role").notNull().default("member"),
    joinedAt: date("joined_at").notNull(),
    createdAt: createdAt(),
  },
  (t) => [uniqueIndex("uk_committee_user").on(t.committeeId, t.userId)],
);

export const committeeReports = pgTable("committee_reports", {
  id: id(),
  committeeId: integer("committee_id")
    .notNull()
    .references(() => committees.id, { onDelete: "cascade" }),
  uploadedBy: integer("uploaded_by")
    .notNull()
    .references(() => users.id, { onDelete: "cascade" }),
  title: varchar("title", { length: 255 }).notNull(),
  filename: varchar("filename", { length: 500 }).notNull(),
  originalName: varchar("original_name", { length: 500 }).notNull(),
  uploadedAt: ts("uploaded_at").notNull().defaultNow(),
});

export const forumCategories = pgTable("forum_categories", {
  id: id(),
  name: varchar("name", { length: 100 }).notNull(),
  description: text("description"),
  slug: varchar("slug", { length: 120 }).notNull().unique("uk_forum_cat_slug"),
  icon: varchar("icon", { length: 50 }).notNull().default("bi-chat-dots-fill"),
  displayOrder: smallint("display_order").notNull().default(0),
  createdBy: integer("created_by")
    .notNull()
    .references(() => users.id, { onDelete: "cascade" }),
  createdAt: createdAt(),
});

export const forumTopics = pgTable(
  "forum_topics",
  {
    id: id(),
    categoryId: integer("category_id")
      .notNull()
      .references(() => forumCategories.id, { onDelete: "cascade" }),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    title: varchar("title", { length: 255 }).notNull(),
    slug: varchar("slug", { length: 300 }).notNull(),
    views: integer("views").notNull().default(0),
    isPinned: boolean("is_pinned").notNull().default(false),
    isLocked: boolean("is_locked").notNull().default(false),
    lastPostAt: ts("last_post_at").notNull().defaultNow(),
    lastPostUserId: integer("last_post_user_id").references(() => users.id, {
      onDelete: "set null",
    }),
    createdAt: createdAt(),
  },
  (t) => [index("idx_ft_category").on(t.categoryId), index("idx_ft_last_post").on(t.lastPostAt)],
);

export const forumPosts = pgTable(
  "forum_posts",
  {
    id: id(),
    topicId: integer("topic_id")
      .notNull()
      .references(() => forumTopics.id, { onDelete: "cascade" }),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    body: text("body").notNull(),
    quotePostId: integer("quote_post_id").references((): AnyPgColumn => forumPosts.id, {
      onDelete: "set null",
    }),
    isDeleted: boolean("is_deleted").notNull().default(false),
    editedAt: ts("edited_at"),
    createdAt: createdAt(),
  },
  (t) => [index("idx_fp_topic").on(t.topicId), index("idx_fp_user").on(t.userId)],
);

export const forumLikes = pgTable(
  "forum_likes",
  {
    id: id(),
    postId: integer("post_id")
      .notNull()
      .references(() => forumPosts.id, { onDelete: "cascade" }),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    createdAt: createdAt(),
  },
  (t) => [uniqueIndex("uk_post_user").on(t.postId, t.userId)],
);

// ── donations ──────────────────────────────────────────────────
export const donationCampaigns = pgTable("donation_campaigns", {
  id: id(),
  title: varchar("title", { length: 255 }).notNull(),
  description: text("description"),
  targetAmount: money("target_amount").notNull().default("0"),
  beneficiaryUserId: integer("beneficiary_user_id").references(() => users.id, {
    onDelete: "set null",
  }),
  beneficiaryName: varchar("beneficiary_name", { length: 255 }),
  slug: varchar("slug", { length: 32 }).notNull().unique("uk_campaign_slug"),
  deadline: date("deadline"),
  showDonors: boolean("show_donors").notNull().default(true),
  status: campaignStatus("status").notNull().default("active"),
  createdBy: integer("created_by")
    .notNull()
    .references(() => users.id, { onDelete: "cascade" }),
  createdAt: createdAt(),
  updatedAt: updatedAt(),
});

export const donationPayments = pgTable(
  "donation_payments",
  {
    id: id(),
    campaignId: integer("campaign_id")
      .notNull()
      .references(() => donationCampaigns.id, { onDelete: "cascade" }),
    donorName: varchar("donor_name", { length: 255 }).notNull(),
    donorEmail: varchar("donor_email", { length: 255 }).notNull(),
    amount: money("amount", 10).notNull(),
    reference: varchar("reference", { length: 255 }).notNull().unique("uk_donation_ref"),
    method: donationMethod("method").notNull().default("paystack"),
    status: donationStatus("status").notNull().default("pending"),
    message: text("message"),
    isAnonymous: boolean("is_anonymous").notNull().default(false),
    recordedBy: integer("recorded_by").references(() => users.id, { onDelete: "set null" }),
    createdAt: createdAt(),
    updatedAt: updatedAt(),
  },
  (t) => [index("idx_dp_campaign").on(t.campaignId)],
);

export const donationWithdrawals = pgTable("donation_withdrawals", {
  id: id(),
  campaignId: integer("campaign_id")
    .notNull()
    .references(() => donationCampaigns.id, { onDelete: "cascade" }),
  amount: money("amount").notNull(),
  notes: text("notes"),
  withdrawnBy: integer("withdrawn_by")
    .notNull()
    .references(() => users.id, { onDelete: "cascade" }),
  createdAt: ts("created_at").defaultNow(),
});

// ── elections ──────────────────────────────────────────────────
export const electionPositions = pgTable(
  "election_positions",
  {
    id: id(),
    title: varchar("title", { length: 255 }).notNull(),
    description: text("description"),
    applicationStart: dt("application_start").notNull(),
    applicationEnd: dt("application_end").notNull(),
    votingStart: dt("voting_start").notNull(),
    votingEnd: dt("voting_end").notNull(),
    candidatesPublished: boolean("candidates_published").notNull().default(false),
    winnerNotified: boolean("winner_notified").notNull().default(false),
    createdBy: integer("created_by")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    createdAt: createdAt(),
    updatedAt: updatedAt(),
  },
  (t) => [index("idx_epos_dates").on(t.votingStart, t.votingEnd)],
);

export const electionApplications = pgTable(
  "election_applications",
  {
    id: id(),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    positionId: integer("position_id")
      .notNull()
      .references(() => electionPositions.id, { onDelete: "cascade" }),
    manifesto: text("manifesto"),
    status: applicationStatus("status").notNull().default("pending"),
    reviewerNotes: text("reviewer_notes"),
    reviewedBy: integer("reviewed_by").references(() => users.id, { onDelete: "set null" }),
    reviewedAt: ts("reviewed_at"),
    createdAt: createdAt(),
    updatedAt: updatedAt(),
  },
  (t) => [uniqueIndex("uk_user_position").on(t.userId, t.positionId)],
);

// No foreign keys on the live table; kept that way so existing rows load unchanged.
export const electionNominations = pgTable(
  "election_nominations",
  {
    id: id(),
    positionId: integer("position_id").notNull(),
    nominatorId: integer("nominator_id").notNull(),
    nomineeId: integer("nominee_id").notNull(),
    message: text("message"),
    createdAt: ts("created_at").defaultNow(),
  },
  (t) => [
    uniqueIndex("uniq_nominator_position").on(t.positionId, t.nominatorId),
    index("idx_nominee").on(t.positionId, t.nomineeId),
  ],
);

export const electionVotes = pgTable(
  "election_votes",
  {
    id: id(),
    voterId: integer("voter_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    positionId: integer("position_id")
      .notNull()
      .references(() => electionPositions.id, { onDelete: "cascade" }),
    applicationId: integer("application_id")
      .notNull()
      .references(() => electionApplications.id, { onDelete: "cascade" }),
    createdAt: createdAt(),
  },
  (t) => [uniqueIndex("uk_voter_position").on(t.voterId, t.positionId)],
);

// ── loans ──────────────────────────────────────────────────────
export const loans = pgTable(
  "loans",
  {
    id: id(),
    userId: integer("user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    amount: money("amount").notNull(),
    purpose: text("purpose").notNull(),
    bankName: varchar("bank_name", { length: 100 }).notNull().default(""),
    accountNumber: varchar("account_number", { length: 20 }).notNull().default(""),
    accountName: varchar("account_name", { length: 200 }).notNull().default(""),
    repaymentPeriod: integer("repayment_period").notNull(), // months
    monthlyAmount: money("monthly_amount").notNull(),
    totalRepaid: money("total_repaid").notNull().default("0"),
    status: loanStatus("status").notNull().default("pending_guarantors"),
    approvedBy: integer("approved_by").references(() => users.id, { onDelete: "set null" }),
    approvedAt: ts("approved_at"),
    disbursedAt: ts("disbursed_at"),
    adminNotes: text("admin_notes"),
    consecutiveMissed: integer("consecutive_missed").notNull().default(0),
    lastRepaymentDate: date("last_repayment_date"),
    createdAt: createdAt(),
    updatedAt: updatedAt(),
  },
  (t) => [index("idx_loan_user").on(t.userId), index("idx_loan_status").on(t.status)],
);

export const loanGuarantors = pgTable(
  "loan_guarantors",
  {
    id: id(),
    loanId: integer("loan_id")
      .notNull()
      .references(() => loans.id, { onDelete: "cascade" }),
    guarantorUserId: integer("guarantor_user_id")
      .notNull()
      .references(() => users.id, { onDelete: "cascade" }),
    status: guarantorStatus("status").notNull().default("pending"),
    respondedAt: ts("responded_at"),
    rejectReason: text("reject_reason"),
    createdAt: createdAt(),
  },
  (t) => [uniqueIndex("uq_loan_guarantor").on(t.loanId, t.guarantorUserId)],
);

export const loanRepayments = pgTable(
  "loan_repayments",
  {
    id: id(),
    loanId: integer("loan_id")
      .notNull()
      .references(() => loans.id, { onDelete: "cascade" }),
    principalAmount: money("principal_amount").notNull(),
    transactionFee: money("transaction_fee").notNull().default("150"),
    totalPaid: money("total_paid").notNull(),
    paymentDate: date("payment_date").notNull(),
    notes: text("notes"),
    method: repaymentMethod("method").notNull().default("admin"),
    reference: varchar("reference", { length: 100 }),
    receiptFile: varchar("receipt_file", { length: 255 }),
    status: repaymentStatus("status").notNull().default("confirmed"),
    verifiedBy: integer("verified_by").references(() => users.id, { onDelete: "set null" }),
    verifiedAt: ts("verified_at"),
    recordedBy: integer("recorded_by").references(() => users.id, { onDelete: "set null" }),
    createdAt: createdAt(),
  },
  (t) => [index("idx_repay_loan").on(t.loanId), index("idx_repay_reference").on(t.reference)],
);

export type User = typeof users.$inferSelect;
export type Role = (typeof userRole.enumValues)[number];
