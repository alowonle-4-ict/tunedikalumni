import Link from "next/link";
import { redirect } from "next/navigation";
import { and, asc, count, eq, inArray, sql } from "drizzle-orm";
import { alias } from "drizzle-orm/pg-core";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { fmtDate, fmtDateTime, timeAgo } from "@/lib/format";
import { avatarUrl } from "@/lib/uploads";
import { FORUM_POSTS_PER_PAGE, FORUM_ROLE_BADGE } from "@/lib/community";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { forumTopicAction } from "../../../community-actions";
import { EditPost, LikeButton, PostBody, QuoteButton, ReplyForm, ViewCounter } from "../../ForumClient";

export const metadata = { title: "Forum Topic" };

export default async function ForumTopicPage({ params, searchParams }: { params: Promise<{ id: string }>; searchParams: Promise<{ page?: string; last?: string }> }) {
  const user = await requireUser();
  const topicId = Number((await params).id) || 0;
  const sp = await searchParams;
  const db = await getDb();
  const T = schema.forumTopics;
  const P = schema.forumPosts;
  const U = schema.users;
  const [topic] = await db
    .select({ t: T, catName: schema.forumCategories.name })
    .from(T)
    .innerJoin(schema.forumCategories, eq(schema.forumCategories.id, T.categoryId))
    .where(eq(T.id, topicId))
    .limit(1);
  if (!topic) redirect("/forum");
  const t = topic.t;
  const isAdmin = user.role === "admin";

  const [{ n: totalPosts }] = await db.select({ n: count() }).from(P).where(and(eq(P.topicId, topicId), eq(P.isDeleted, false)));
  const totalPages = Math.max(1, Math.ceil(totalPosts / FORUM_POSTS_PER_PAGE));
  if (sp.last) redirect(`/forum/topic/${topicId}?page=${totalPages}#reply-form`);
  const page = Math.max(1, Math.min(Number(sp.page ?? 1) || 1, totalPages));

  const QP = alias(schema.forumPosts, "qp");
  const QU = alias(schema.users, "qu");
  const posts = await db
    .select({
      p: P,
      firstName: U.firstName,
      lastName: U.lastName,
      profilePicture: U.profilePicture,
      role: U.role,
      joined: U.createdAt,
      postCount: sql<number>`(select count(*) from forum_posts x where x.user_id = "forum_posts"."user_id" and x.is_deleted = false)::int`,
      quoteBody: QP.body,
      quoteFirst: QU.firstName,
      quoteLast: QU.lastName,
    })
    .from(P)
    .innerJoin(U, eq(U.id, P.userId))
    .leftJoin(QP, eq(QP.id, P.quotePostId))
    .leftJoin(QU, eq(QU.id, QP.userId))
    .where(eq(P.topicId, topicId))
    .orderBy(asc(P.createdAt), asc(P.id))
    .limit(FORUM_POSTS_PER_PAGE)
    .offset((page - 1) * FORUM_POSTS_PER_PAGE);

  const ids = posts.map((r) => r.p.id);
  const likes = ids.length
    ? await db
        .select({ postId: schema.forumLikes.postId, n: count(), mine: sql<boolean>`bool_or(${schema.forumLikes.userId} = ${user.id})` })
        .from(schema.forumLikes)
        .where(inArray(schema.forumLikes.postId, ids))
        .groupBy(schema.forumLikes.postId)
    : [];
  const likeMap = new Map(likes.map((l) => [l.postId, l]));
  const categories = isAdmin ? await db.select({ id: schema.forumCategories.id, name: schema.forumCategories.name }).from(schema.forumCategories).orderBy(asc(schema.forumCategories.displayOrder)) : [];
  const [firstPost] = await db.select({ id: P.id }).from(P).where(eq(P.topicId, topicId)).orderBy(asc(P.createdAt), asc(P.id)).limit(1);
  const canReply = !t.isLocked || isAdmin;

  return (
    <>
      <ViewCounter topicId={topicId} />
      <nav aria-label="breadcrumb">
        <ol className="breadcrumb small mb-2">
          <li className="breadcrumb-item"><Link href="/forum">Forum</Link></li>
          <li className="breadcrumb-item"><Link href={`/forum/category/${t.categoryId}`}>{topic.catName}</Link></li>
          <li className="breadcrumb-item active text-truncate" style={{ maxWidth: 260 }}>{t.title}</li>
        </ol>
      </nav>
      <div className="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-3">
        <div>
          <h3 className="fw-bold mb-1">
            {t.isPinned && <i className="bi bi-pin-angle-fill text-warning me-2" />}
            {t.title}
          </h3>
          <div className="text-muted small d-flex gap-3 flex-wrap">
            {t.isLocked && <span className="badge bg-secondary"><i className="bi bi-lock-fill me-1" />Locked</span>}
            <span><i className="bi bi-chat-left-text me-1" />{Math.max(0, totalPosts - 1)} replies</span>
            <span><i className="bi bi-eye me-1" />{t.views.toLocaleString()} views</span>
          </div>
        </div>
        {isAdmin && (
          <div className="d-flex gap-2 flex-wrap">
            <PostForm action={forumTopicAction}>
              <input type="hidden" name="topic_id" value={topicId} />
              <input type="hidden" name="page" value={page} />
              <input type="hidden" name="action" value="toggle_pin" />
              <button className={`btn btn-sm ${t.isPinned ? "btn-warning" : "btn-outline-warning"}`}><i className="bi bi-pin-angle me-1" />{t.isPinned ? "Unpin" : "Pin"}</button>
            </PostForm>
            <PostForm action={forumTopicAction}>
              <input type="hidden" name="topic_id" value={topicId} />
              <input type="hidden" name="page" value={page} />
              <input type="hidden" name="action" value="toggle_lock" />
              <button className={`btn btn-sm ${t.isLocked ? "btn-secondary" : "btn-outline-secondary"}`}><i className={`bi bi-lock${t.isLocked ? "-fill" : ""} me-1`} />{t.isLocked ? "Unlock" : "Lock"}</button>
            </PostForm>
            <PostForm action={forumTopicAction} className="d-flex gap-1">
              <input type="hidden" name="topic_id" value={topicId} />
              <input type="hidden" name="page" value={page} />
              <input type="hidden" name="action" value="move_topic" />
              <select name="new_category_id" className="form-select form-select-sm" defaultValue={t.categoryId} style={{ width: 150 }}>
                {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <button className="btn btn-sm btn-outline-primary">Move</button>
            </PostForm>
          </div>
        )}
      </div>
      <Flash />
      {t.isLocked && (
        <div className="alert alert-secondary small"><i className="bi bi-lock-fill me-2" />This topic is locked. {isAdmin ? "As an admin you can still reply." : "No new replies can be posted."}</div>
      )}

      <div className="card shadow-sm mb-4">
        {posts.map(({ p, firstName, lastName, profilePicture, role, joined, postCount, quoteBody, quoteFirst, quoteLast }, i) => {
          const own = p.userId === user.id;
          const young = Date.now() - p.createdAt.getTime() < 1_800_000;
          const canChange = !p.isDeleted && (isAdmin || (own && young));
          const [roleLabel, roleBg] = FORUM_ROLE_BADGE[role] ?? FORUM_ROLE_BADGE.member;
          const like = likeMap.get(p.id);
          const isOpener = p.id === firstPost?.id;
          return (
            <div key={p.id} id={`post-${p.id}`} className="forum-post d-flex gap-3 p-3">
              <div className="forum-post-user text-center flex-shrink-0">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={avatarUrl({ profilePicture, firstName, lastName })} alt="" className="rounded-circle mb-1" style={{ width: 48, height: 48, objectFit: "cover" }} />
                <div className="fw-semibold small text-truncate">{firstName} {lastName}</div>
                <span className={`badge bg-${roleBg}`} style={{ fontSize: ".62rem" }}>{roleLabel}</span>
                <div className="user-meta text-muted mt-1" style={{ fontSize: ".68rem" }}>
                  <div>{postCount} post{postCount === 1 ? "" : "s"}</div>
                  <div>Joined {fmtDate(joined)}</div>
                </div>
              </div>
              <div className="flex-grow-1" style={{ minWidth: 0 }}>
                <div className="d-flex justify-content-between text-muted mb-2" style={{ fontSize: ".75rem" }}>
                  <span title={fmtDateTime(p.createdAt)}>{timeAgo(p.createdAt)}{p.editedAt && <em> · edited</em>}</span>
                  <span>#{(page - 1) * FORUM_POSTS_PER_PAGE + i + 1}</span>
                </div>
                {p.isDeleted ? (
                  <p className="post-deleted mb-0"><i className="bi bi-trash me-1" />This post has been deleted.</p>
                ) : (
                  <>
                    {p.quotePostId && quoteBody && (
                      <div className="quote-block">
                        <div className="small fw-semibold text-muted mb-1"><i className="bi bi-quote me-1" />{quoteFirst} {quoteLast} wrote:</div>
                        <div style={{ whiteSpace: "pre-wrap" }}>{quoteBody.length > 300 ? `${quoteBody.slice(0, 300)}…` : quoteBody}</div>
                      </div>
                    )}
                    <PostBody text={p.body} className="post-body" />
                    <div className="d-flex gap-2 mt-3 flex-wrap align-items-start">
                      <LikeButton postId={p.id} liked={!!like?.mine} count={like?.n ?? 0} />
                      {canReply && <QuoteButton postId={p.id} author={`${firstName} ${lastName}`} body={p.body} />}
                      {canChange && (
                        <PostForm action={forumTopicAction} confirm={isOpener && isAdmin ? "This is the opening post — deleting it deletes the whole topic. Continue?" : "Delete this post?"}>
                          <input type="hidden" name="topic_id" value={topicId} />
                          <input type="hidden" name="post_id" value={p.id} />
                          <input type="hidden" name="page" value={page} />
                          <input type="hidden" name="action" value="delete_post" />
                          <button className="btn btn-sm btn-outline-danger"><i className="bi bi-trash me-1" />Delete</button>
                        </PostForm>
                      )}
                      {canChange && <EditPost action={forumTopicAction} topicId={topicId} postId={p.id} page={page} body={p.body} />}
                    </div>
                  </>
                )}
              </div>
            </div>
          );
        })}
      </div>
      <div id="bottom" />

      {totalPages > 1 && (
        <nav className="mb-4">
          <ul className="pagination pagination-sm justify-content-center">
            {Array.from({ length: totalPages }, (_, i) => i + 1).map((p) => (
              <li key={p} className={`page-item ${p === page ? "active" : ""}`}>
                <Link className="page-link" href={`/forum/topic/${topicId}?page=${p}`}>{p}</Link>
              </li>
            ))}
          </ul>
        </nav>
      )}

      {canReply ? (
        <div className="card shadow-sm">
          <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-reply me-2" />Post a Reply</div>
          <div className="card-body">
            <ReplyForm action={forumTopicAction} topicId={topicId} page={page} locked={t.isLocked} />
          </div>
        </div>
      ) : null}
    </>
  );
}
