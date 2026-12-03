import Link from "next/link";
import { asc, desc, eq, sql } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireRole } from "@/lib/auth";
import { timeAgo } from "@/lib/format";
import { Flash } from "@/components/Flash";
import { PostForm } from "@/components/PostForm";
import { SubmitButton } from "@/components/forms";
import { forumAdminAction } from "../../community-actions";

export const metadata = { title: "Forum" };

export default async function AdminForumPage() {
  await requireRole("admin");
  const db = await getDb();
  const FC = schema.forumCategories;
  const T = schema.forumTopics;
  const U = schema.users;
  const [cats, topics] = await Promise.all([
    db
      .select({ c: FC, topics: sql<number>`(select count(*) from forum_topics t where t.category_id = "forum_categories"."id")::int` })
      .from(FC)
      .orderBy(asc(FC.displayOrder), asc(FC.name)),
    db
      .select({
        t: T,
        cat: FC.name,
        firstName: U.firstName,
        lastName: U.lastName,
        posts: sql<number>`(select count(*) from forum_posts p where p.topic_id = "forum_topics"."id" and p.is_deleted = false)::int`,
      })
      .from(T)
      .innerJoin(FC, eq(FC.id, T.categoryId))
      .innerJoin(U, eq(U.id, T.userId))
      .orderBy(desc(T.lastPostAt))
      .limit(50),
  ]);

  return (
    <>
      <div className="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
          <h4 className="fw-bold mb-1"><i className="bi bi-chat-dots-fill me-2 text-primary" />Forum</h4>
          <p className="text-muted small mb-0">Manage categories and moderate topics.</p>
        </div>
        <Link href="/forum" className="btn btn-sm btn-outline-primary"><i className="bi bi-box-arrow-up-right me-1" />Open Forum</Link>
      </div>
      <Flash />
      <div className="row g-4">
        <div className="col-lg-5">
          <div className="card shadow-sm mb-4">
            <div className="card-header bg-white fw-semibold py-3"><i className="bi bi-plus-circle me-2" />New Category</div>
            <div className="card-body">
              <PostForm action={forumAdminAction}>
                <input type="hidden" name="action" value="create_category" />
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Name <span className="text-danger">*</span></label>
                  <input type="text" name="name" className="form-control form-control-sm" maxLength={100} required />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">Description</label>
                  <textarea name="description" className="form-control form-control-sm" rows={2} />
                </div>
                <div className="row g-2 mb-3">
                  <div className="col-8">
                    <label className="form-label small fw-semibold">Icon (Bootstrap icon class)</label>
                    <input type="text" name="icon" className="form-control form-control-sm" defaultValue="bi-chat-dots-fill" pattern="bi-[a-z0-9-]+" />
                  </div>
                  <div className="col-4">
                    <label className="form-label small fw-semibold">Order</label>
                    <input type="number" name="display_order" className="form-control form-control-sm" defaultValue={0} />
                  </div>
                </div>
                <SubmitButton icon="bi-plus-lg" className="btn btn-sm btn-primary">Create Category</SubmitButton>
              </PostForm>
            </div>
          </div>

          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3">Categories <span className="badge bg-secondary ms-1">{cats.length}</span></div>
            {cats.length === 0 ? (
              <div className="card-body text-muted small text-center py-4">No categories yet.</div>
            ) : (
              <div className="list-group list-group-flush">
                {cats.map(({ c, topics: n }) => (
                  <details key={c.id} className="list-group-item">
                    <summary className="d-flex align-items-center gap-2" style={{ cursor: "pointer", listStyle: "none" }}>
                      <i className={`bi ${c.icon} text-primary`} />
                      <span className="fw-semibold flex-grow-1">{c.name}</span>
                      <span className="badge bg-light text-dark border">{n} topic{n === 1 ? "" : "s"}</span>
                      <i className="bi bi-pencil text-muted small" />
                    </summary>
                    <PostForm action={forumAdminAction} className="mt-3">
                      <input type="hidden" name="action" value="edit_category" />
                      <input type="hidden" name="category_id" value={c.id} />
                      <input type="text" name="name" className="form-control form-control-sm mb-2" defaultValue={c.name} maxLength={100} required />
                      <textarea name="description" className="form-control form-control-sm mb-2" rows={2} defaultValue={c.description ?? ""} />
                      <div className="row g-2 mb-2">
                        <div className="col-8"><input type="text" name="icon" className="form-control form-control-sm" defaultValue={c.icon} pattern="bi-[a-z0-9-]+" /></div>
                        <div className="col-4"><input type="number" name="display_order" className="form-control form-control-sm" defaultValue={c.displayOrder} /></div>
                      </div>
                      <button className="btn btn-sm btn-outline-primary">Save</button>
                    </PostForm>
                    {n === 0 && (
                      <PostForm action={forumAdminAction} confirm={`Delete category "${c.name}"?`} className="mt-2">
                        <input type="hidden" name="action" value="delete_category" />
                        <input type="hidden" name="category_id" value={c.id} />
                        <button className="btn btn-sm btn-outline-danger"><i className="bi bi-trash me-1" />Delete</button>
                      </PostForm>
                    )}
                  </details>
                ))}
              </div>
            )}
          </div>
        </div>

        <div className="col-lg-7">
          <div className="card shadow-sm">
            <div className="card-header bg-white fw-semibold py-3">Recent Topics</div>
            {topics.length === 0 ? (
              <div className="card-body text-muted small text-center py-5">No topics yet.</div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr><th>Topic</th><th>Posts</th><th>Activity</th><th /></tr>
                  </thead>
                  <tbody>
                    {topics.map(({ t, cat, firstName, lastName, posts }) => (
                      <tr key={t.id}>
                        <td>
                          <Link href={`/forum/topic/${t.id}`} className="fw-semibold text-decoration-none">
                            {t.isPinned && <i className="bi bi-pin-angle-fill text-warning me-1" />}
                            {t.isLocked && <i className="bi bi-lock-fill text-secondary me-1" />}
                            {t.title}
                          </Link>
                          <div className="text-muted" style={{ fontSize: ".72rem" }}>{cat} · {firstName} {lastName}</div>
                        </td>
                        <td>{posts}</td>
                        <td className="text-nowrap">{timeAgo(t.lastPostAt)}</td>
                        <td className="text-nowrap text-end">
                          <PostForm action={forumAdminAction} className="d-inline">
                            <input type="hidden" name="action" value="toggle_pin" />
                            <input type="hidden" name="topic_id" value={t.id} />
                            <button className="btn btn-sm btn-outline-warning me-1" title={t.isPinned ? "Unpin" : "Pin"}><i className="bi bi-pin-angle" /></button>
                          </PostForm>
                          <PostForm action={forumAdminAction} className="d-inline">
                            <input type="hidden" name="action" value="toggle_lock" />
                            <input type="hidden" name="topic_id" value={t.id} />
                            <button className="btn btn-sm btn-outline-secondary me-1" title={t.isLocked ? "Unlock" : "Lock"}><i className={`bi bi-${t.isLocked ? "unlock" : "lock"}`} /></button>
                          </PostForm>
                          <PostForm action={forumAdminAction} confirm="Delete this topic and all its posts?" className="d-inline">
                            <input type="hidden" name="action" value="delete_topic" />
                            <input type="hidden" name="topic_id" value={t.id} />
                            <button className="btn btn-sm btn-outline-danger" title="Delete"><i className="bi bi-trash" /></button>
                          </PostForm>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      </div>
    </>
  );
}
