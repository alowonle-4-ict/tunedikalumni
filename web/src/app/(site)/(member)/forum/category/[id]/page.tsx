import Link from "next/link";
import { redirect } from "next/navigation";
import { count, desc, eq, sql } from "drizzle-orm";
import { alias } from "drizzle-orm/pg-core";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { timeAgo } from "@/lib/format";
import { avatarUrl } from "@/lib/uploads";
import { FORUM_TOPICS_PER_PAGE } from "@/lib/community";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Forum" };

export default async function ForumCategoryPage({ params, searchParams }: { params: Promise<{ id: string }>; searchParams: Promise<{ page?: string }> }) {
  await requireUser();
  const id = Number((await params).id) || 0;
  const page = Math.max(1, Number((await searchParams).page ?? 1) || 1);
  const db = await getDb();
  const [cat] = await db.select().from(schema.forumCategories).where(eq(schema.forumCategories.id, id)).limit(1);
  if (!cat) redirect("/forum");
  const T = schema.forumTopics;
  const U = schema.users;
  const LU = alias(schema.users, "lu");
  const [[{ n: total }], topics] = await Promise.all([
    db.select({ n: count() }).from(T).where(eq(T.categoryId, id)),
    db
      .select({
        t: T,
        firstName: U.firstName,
        lastName: U.lastName,
        profilePicture: U.profilePicture,
        lastFirst: LU.firstName,
        lastLast: LU.lastName,
        replies: sql<number>`((select count(*) from forum_posts p where p.topic_id = "forum_topics"."id" and p.is_deleted = false) - 1)::int`,
      })
      .from(T)
      .innerJoin(U, eq(U.id, T.userId))
      .leftJoin(LU, eq(LU.id, T.lastPostUserId))
      .where(eq(T.categoryId, id))
      .orderBy(desc(T.isPinned), desc(T.lastPostAt))
      .limit(FORUM_TOPICS_PER_PAGE)
      .offset((page - 1) * FORUM_TOPICS_PER_PAGE),
  ]);
  const pages = Math.max(1, Math.ceil(total / FORUM_TOPICS_PER_PAGE));

  return (
    <>
      <nav aria-label="breadcrumb">
        <ol className="breadcrumb small mb-2">
          <li className="breadcrumb-item"><Link href="/forum">Forum</Link></li>
          <li className="breadcrumb-item active">{cat.name}</li>
        </ol>
      </nav>
      <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <div>
          <h3 className="fw-bold mb-1"><i className={`bi ${cat.icon} me-2 text-primary`} />{cat.name}</h3>
          {cat.description && <p className="text-muted small mb-0">{cat.description}</p>}
        </div>
        <Link href={`/forum/new?category=${id}`} className="btn btn-primary"><i className="bi bi-plus-lg me-1" />New Topic</Link>
      </div>
      <Flash />
      {topics.length === 0 ? (
        <div className="card shadow-sm">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-chat-square fs-1" />
            <p className="mt-3 mb-2">No topics yet. Be the first to start a discussion!</p>
            <Link href={`/forum/new?category=${id}`} className="btn btn-primary btn-sm">Start a Topic</Link>
          </div>
        </div>
      ) : (
        <div className="card shadow-sm overflow-hidden">
          {topics.map(({ t, firstName, lastName, profilePicture, lastFirst, lastLast, replies }, i) => (
            <div key={t.id} className={`topic-row px-3 py-3 d-flex align-items-center gap-3 ${t.isPinned ? "pinned" : ""} ${i > 0 ? "border-top" : ""}`}>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={avatarUrl({ profilePicture, firstName, lastName })} alt="" className="rounded-circle flex-shrink-0 d-none d-sm-block" style={{ width: 40, height: 40, objectFit: "cover" }} />
              <div className="flex-grow-1" style={{ minWidth: 0 }}>
                <Link href={`/forum/topic/${t.id}`} className="fw-semibold text-decoration-none text-dark">
                  {t.isPinned && <i className="bi bi-pin-angle-fill text-warning me-1" title="Pinned" />}
                  {t.isLocked && <i className="bi bi-lock-fill text-secondary me-1" title="Locked" />}
                  {t.title}
                </Link>
                <div className="text-muted" style={{ fontSize: ".75rem" }}>
                  by {firstName} {lastName} · {timeAgo(t.createdAt)}
                </div>
              </div>
              <div className="text-center d-none d-md-block" style={{ minWidth: 60 }}>
                <div className="fw-bold small">{Math.max(0, replies)}</div>
                <div className="text-muted" style={{ fontSize: ".65rem", textTransform: "uppercase" }}>Replies</div>
              </div>
              <div className="text-center d-none d-md-block" style={{ minWidth: 60 }}>
                <div className="fw-bold small">{t.views.toLocaleString()}</div>
                <div className="text-muted" style={{ fontSize: ".65rem", textTransform: "uppercase" }}>Views</div>
              </div>
              <div className="text-end flex-shrink-0" style={{ fontSize: ".75rem", minWidth: 100 }}>
                <Link href={`/forum/topic/${t.id}?last=1`} className="text-muted text-decoration-none">
                  {timeAgo(t.lastPostAt)}
                  {lastFirst && <div>by {lastFirst} {lastLast}</div>}
                </Link>
              </div>
            </div>
          ))}
        </div>
      )}
      {pages > 1 && (
        <nav className="mt-4">
          <ul className="pagination pagination-sm justify-content-center">
            {Array.from({ length: pages }, (_, i) => i + 1).map((p) => (
              <li key={p} className={`page-item ${p === page ? "active" : ""}`}>
                <Link className="page-link" href={`/forum/category/${id}?page=${p}`}>{p}</Link>
              </li>
            ))}
          </ul>
        </nav>
      )}
    </>
  );
}
