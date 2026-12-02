import Link from "next/link";
import { sql } from "drizzle-orm";
import { getDb } from "@/db";
import { requireUser } from "@/lib/auth";
import { timeAgo } from "@/lib/format";
import { rowsOf } from "@/lib/staff";
import { Flash } from "@/components/Flash";

export const metadata = { title: "Discussion Forum" };

type Cat = {
  id: number;
  name: string;
  description: string | null;
  icon: string;
  topic_count: number;
  post_count: number;
  last_topic_id: number | null;
  last_topic_title: string | null;
  last_activity: string | null;
  last_poster_name: string | null;
};

export default async function ForumPage() {
  const user = await requireUser();
  const db = await getDb();
  const [cats, totals] = await Promise.all([
    db.execute(sql`
      select fc.id, fc.name, fc.description, fc.icon,
             (select count(*) from forum_topics where category_id = fc.id)::int as topic_count,
             (select count(*) from forum_posts fp join forum_topics ft on ft.id = fp.topic_id where ft.category_id = fc.id and fp.is_deleted = false)::int as post_count,
             lt.id as last_topic_id, lt.title as last_topic_title, lt.last_post_at as last_activity,
             (select u.first_name || ' ' || u.last_name from users u where u.id = lt.last_post_user_id) as last_poster_name
      from forum_categories fc
      left join lateral (select id, title, last_post_at, last_post_user_id from forum_topics where category_id = fc.id order by last_post_at desc limit 1) lt on true
      order by fc.display_order asc, fc.name asc`),
    db.execute(sql`
      select (select count(*) from forum_topics)::int as topics,
             (select count(*) from forum_posts where is_deleted = false)::int as posts,
             (select count(distinct user_id) from forum_posts where is_deleted = false)::int as users`),
  ]);
  const categories = rowsOf<Cat>(cats);
  const t = rowsOf<{ topics: number; posts: number; users: number }>(totals)[0];

  return (
    <>
      <div className="mb-4">
        <h2 className="fw-bold mb-1"><i className="bi bi-chat-dots-fill me-2 text-primary" />Discussion Forum</h2>
        <p className="text-muted small mb-0">Connect, share and discuss with fellow alumni</p>
      </div>
      <Flash />
      {categories.length === 0 ? (
        <div className="card shadow-sm">
          <div className="card-body text-center py-5 text-muted">
            <i className="bi bi-chat-square-dots fs-1" />
            <p className="mt-3 mb-0">No forum categories have been created yet. Check back later.</p>
            {user.role === "admin" && (
              <Link href="/admin/forum" className="btn btn-primary btn-sm mt-3"><i className="bi bi-plus me-1" />Create First Category</Link>
            )}
          </div>
        </div>
      ) : (
        <div className="card shadow-sm overflow-hidden">
          {categories.map((c, i) => (
            <div key={c.id} className={`forum-cat-row ${i > 0 ? "border-top" : ""}`}>
              <div className="d-flex align-items-center gap-3 px-3 px-sm-4 py-3 flex-wrap">
                <div className="flex-shrink-0 d-none d-sm-flex align-items-center justify-content-center rounded-circle" style={{ width: 48, height: 48, background: "rgba(13,71,161,.1)" }}>
                  <i className={`bi ${c.icon} fs-4 text-primary`} />
                </div>
                <div className="flex-grow-1" style={{ minWidth: 0 }}>
                  <Link href={`/forum/category/${c.id}`} className="fw-bold text-decoration-none text-dark d-block">{c.name}</Link>
                  {c.description && <div className="text-muted small">{c.description}</div>}
                  {c.last_topic_id ? (
                    <div className="mt-1" style={{ fontSize: ".75rem" }}>
                      <i className="bi bi-arrow-return-right text-muted me-1" />
                      <Link href={`/forum/topic/${c.last_topic_id}`} className="text-muted text-decoration-none">
                        {(c.last_topic_title ?? "").length > 55 ? `${c.last_topic_title!.slice(0, 54)}…` : c.last_topic_title}
                      </Link>
                      {c.last_poster_name && <span className="text-muted"> by {c.last_poster_name}</span>}
                      {c.last_activity && <span className="text-muted"> · {timeAgo(new Date(c.last_activity))}</span>}
                    </div>
                  ) : (
                    <div className="text-muted mt-1" style={{ fontSize: ".75rem" }}><em>No topics yet.</em></div>
                  )}
                </div>
                <div className="d-flex gap-4 text-center flex-shrink-0 ms-auto">
                  <div>
                    <div className="fw-bold">{c.topic_count.toLocaleString()}</div>
                    <div className="text-muted" style={{ fontSize: ".7rem", textTransform: "uppercase" }}>Topics</div>
                  </div>
                  <div>
                    <div className="fw-bold">{c.post_count.toLocaleString()}</div>
                    <div className="text-muted" style={{ fontSize: ".7rem", textTransform: "uppercase" }}>Posts</div>
                  </div>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}
      <div className="d-flex justify-content-center gap-4 mt-4 text-muted small flex-wrap">
        <span><i className="bi bi-chat-square-text me-1" />{t.topics.toLocaleString()} topics</span>
        <span><i className="bi bi-chat-left-text me-1" />{t.posts.toLocaleString()} posts</span>
        <span><i className="bi bi-people me-1" />{t.users.toLocaleString()} participants</span>
      </div>
    </>
  );
}
