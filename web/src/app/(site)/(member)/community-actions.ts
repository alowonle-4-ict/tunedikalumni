"use server";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { and, asc, count, eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { setFlash } from "@/lib/flash";
import { MAX_UPLOAD_BYTES, RECEIPT_TYPES, saveUpload } from "@/lib/storage";
import { forumSlug, FORUM_POSTS_PER_PAGE, isChair } from "@/lib/community";

const str = (fd: FormData, k: string) => String(fd.get(k) ?? "").trim();
const num = (fd: FormData, k: string) => Number(fd.get(k) ?? 0) || 0;

// ── Events ───────────────────────────────────────────────────────
export async function rsvpAction(fd: FormData): Promise<void> {
  const user = await requireUser();
  const eventId = num(fd, "event_id");
  const db = await getDb();
  const E = schema.events;
  const R = schema.eventRsvps;
  const [ev] = await db.select().from(E).where(eq(E.id, eventId)).limit(1);
  if (ev && ev.isRsvp && ev.status === "upcoming") {
    const [mine] = await db.select({ id: R.id }).from(R).where(and(eq(R.eventId, eventId), eq(R.userId, user.id))).limit(1);
    if (mine) {
      await db.delete(R).where(eq(R.id, mine.id));
      await setFlash("info", "You have cancelled your RSVP.");
    } else {
      const [{ n }] = await db.select({ n: count() }).from(R).where(eq(R.eventId, eventId));
      if (ev.maxRsvp && n >= ev.maxRsvp) {
        await setFlash("warning", "This event is fully booked.");
      } else {
        await db.insert(R).values({ eventId, userId: user.id }).onConflictDoNothing();
        await setFlash("success", "RSVP confirmed! We look forward to seeing you.");
      }
    }
  }
  redirect("/events");
}

// ── Committees (chair actions) ───────────────────────────────────
export async function committeeChairAction(fd: FormData): Promise<void> {
  const user = await requireUser();
  const id = num(fd, "committee_id");
  const action = str(fd, "action");
  const backTo = str(fd, "from") === "detail" ? `/committees/${id}` : "/committees";
  if (!(await isChair(user.id, id))) {
    await setFlash("danger", "Only the committee chair can perform this action.");
  } else if (action === "complete" || action === "dissolve") {
    const status = action === "complete" ? "completed" : "dissolved";
    const db = await getDb();
    await db.update(schema.committees).set({ status }).where(eq(schema.committees.id, id));
    await setFlash("success", `Committee marked as ${status}.`);
    if (status === "dissolved" && !["admin", "financial_secretary"].includes(user.role)) redirect("/committees");
  }
  redirect(backTo);
}

export async function uploadCommitteeReport(fd: FormData): Promise<void> {
  const user = await requireUser();
  const id = num(fd, "committee_id");
  const title = str(fd, "report_title");
  const file = fd.get("report_file") as File | null;
  if (!(await isChair(user.id, id))) {
    await setFlash("danger", "Only the committee chair can upload reports.");
  } else if (!title || !file || file.size === 0) {
    await setFlash("danger", "Please provide a title and select a PDF file.");
  } else {
    const up = await saveUpload("committee_reports", file, { allowed: RECEIPT_TYPES, maxBytes: MAX_UPLOAD_BYTES, private: true, label: "PDF, JPG, PNG, GIF" });
    if (!up.ok) {
      await setFlash("danger", `Upload failed: ${up.error}`);
    } else {
      const db = await getDb();
      await db.insert(schema.committeeReports).values({ committeeId: id, uploadedBy: user.id, title: title.slice(0, 255), filename: up.value, originalName: (file.name || "report").slice(0, 500) });
      await setFlash("success", "Report uploaded successfully.");
    }
  }
  redirect(`/committees/${id}`);
}

// ── Forum ────────────────────────────────────────────────────────
export type ForumState = { errors?: string[] };

export async function newTopicAction(_s: ForumState, fd: FormData): Promise<ForumState> {
  const user = await requireUser();
  const categoryId = num(fd, "category_id");
  const title = str(fd, "title");
  const body = str(fd, "body");
  const errors: string[] = [];
  if (title.length < 5) errors.push("Title must be at least 5 characters.");
  if (title.length > 255) errors.push("Title must be under 255 characters.");
  if (body.length < 10) errors.push("Post body must be at least 10 characters.");
  const db = await getDb();
  const [cat] = await db.select({ id: schema.forumCategories.id }).from(schema.forumCategories).where(eq(schema.forumCategories.id, categoryId)).limit(1);
  if (!cat) errors.push("Category not found.");
  if (errors.length) return { errors };
  const topicId = await db.transaction(async (tx) => {
    const [t] = await tx
      .insert(schema.forumTopics)
      .values({ categoryId, userId: user.id, title, slug: forumSlug(title), lastPostUserId: user.id })
      .returning({ id: schema.forumTopics.id });
    await tx.insert(schema.forumPosts).values({ topicId: t.id, userId: user.id, body });
    return t.id;
  });
  redirect(`/forum/topic/${topicId}`);
}

async function loadTopic(topicId: number) {
  const db = await getDb();
  const [t] = await db.select().from(schema.forumTopics).where(eq(schema.forumTopics.id, topicId)).limit(1);
  return t ?? null;
}

async function pageOfLastPost(topicId: number): Promise<number> {
  const db = await getDb();
  const P = schema.forumPosts;
  const [{ n }] = await db.select({ n: count() }).from(P).where(and(eq(P.topicId, topicId), eq(P.isDeleted, false)));
  return Math.max(1, Math.ceil(n / FORUM_POSTS_PER_PAGE));
}

export async function forumTopicAction(fd: FormData): Promise<void> {
  const user = await requireUser();
  const topicId = num(fd, "topic_id");
  const action = str(fd, "action");
  const page = Math.max(1, num(fd, "page"));
  const isAdmin = user.role === "admin";
  const topic = await loadTopic(topicId);
  if (!topic) {
    await setFlash("danger", "Topic not found.");
    redirect("/forum");
  }
  const db = await getDb();
  const P = schema.forumPosts;
  const T = schema.forumTopics;
  const url = (p: number, hash = "") => `/forum/topic/${topicId}?page=${p}${hash}`;

  if (action === "reply") {
    if (topic.isLocked && !isAdmin) {
      await setFlash("danger", "This topic is locked.");
      redirect(url(page));
    }
    const body = str(fd, "body");
    if (!body) {
      await setFlash("danger", "Reply cannot be empty.");
      redirect(url(page, "#reply-form"));
    }
    let quote: number | null = num(fd, "quote_post_id") || null;
    if (quote) {
      const [q] = await db.select({ id: P.id }).from(P).where(and(eq(P.id, quote), eq(P.topicId, topicId))).limit(1);
      if (!q) quote = null;
    }
    await db.insert(P).values({ topicId, userId: user.id, body, quotePostId: quote });
    await db.update(T).set({ lastPostAt: new Date(), lastPostUserId: user.id }).where(eq(T.id, topicId));
    redirect(url(await pageOfLastPost(topicId), "#bottom"));
  }

  if (action === "edit_post" || action === "delete_post") {
    const postId = num(fd, "post_id");
    const [post] = await db.select().from(P).where(and(eq(P.id, postId), eq(P.topicId, topicId))).limit(1);
    // Members may change their own post for 30 minutes; admins any time.
    const allowed = !!post && !post.isDeleted && (isAdmin || (post.userId === user.id && Date.now() - post.createdAt.getTime() < 1_800_000));
    if (!allowed) {
      await setFlash("danger", action === "edit_post" ? "Cannot edit this post." : "Cannot delete this post.");
    } else if (action === "edit_post") {
      const body = str(fd, "body");
      if (!body) await setFlash("danger", "Post cannot be empty.");
      else {
        await db.update(P).set({ body, editedAt: new Date() }).where(eq(P.id, postId));
        await setFlash("success", "Post updated.");
      }
    } else {
      const [first] = await db.select({ id: P.id }).from(P).where(eq(P.topicId, topicId)).orderBy(asc(P.createdAt), asc(P.id)).limit(1);
      if (first?.id === postId && isAdmin) {
        await db.delete(T).where(eq(T.id, topicId));
        await setFlash("success", "Topic deleted.");
        redirect(`/forum/category/${topic.categoryId}`);
      }
      await db.update(P).set({ isDeleted: true }).where(eq(P.id, postId));
      await setFlash("success", "Post deleted.");
    }
    redirect(url(page));
  }

  if (isAdmin && action === "toggle_pin") await db.update(T).set({ isPinned: sql`not ${T.isPinned}` }).where(eq(T.id, topicId));
  if (isAdmin && action === "toggle_lock") await db.update(T).set({ isLocked: sql`not ${T.isLocked}` }).where(eq(T.id, topicId));
  if (isAdmin && action === "move_topic") {
    const cat = num(fd, "new_category_id");
    if (cat > 0 && cat !== topic.categoryId) await db.update(T).set({ categoryId: cat }).where(eq(T.id, topicId));
  }
  redirect(url(page));
}

/** Like / unlike a post (the PHP api/forum_like.php). */
export async function toggleLikeAction(postId: number): Promise<{ liked: boolean; count: number } | { error: string }> {
  const user = await requireUser();
  const db = await getDb();
  const P = schema.forumPosts;
  const L = schema.forumLikes;
  const [post] = await db.select({ id: P.id }).from(P).where(and(eq(P.id, postId), eq(P.isDeleted, false))).limit(1);
  if (!post) return { error: "Post not found." };
  const del = await db.delete(L).where(and(eq(L.postId, postId), eq(L.userId, user.id))).returning({ id: L.id });
  const liked = del.length === 0;
  if (liked) await db.insert(L).values({ postId, userId: user.id }).onConflictDoNothing();
  const [{ n }] = await db.select({ n: count() }).from(L).where(eq(L.postId, postId));
  return { liked, count: n };
}

/** Counts a topic view once per browser session (PHP used $_SESSION). */
export async function recordTopicView(topicId: number): Promise<void> {
  const jar = await cookies();
  const seen = (jar.get("tunedik_fv")?.value ?? "").split(".").filter(Boolean);
  if (seen.includes(String(topicId))) return;
  const db = await getDb();
  await db.update(schema.forumTopics).set({ views: sql`${schema.forumTopics.views} + 1` }).where(eq(schema.forumTopics.id, topicId));
  jar.set("tunedik_fv", [...seen.slice(-99), topicId].join("."), { path: "/forum", httpOnly: true, sameSite: "lax" });
}

