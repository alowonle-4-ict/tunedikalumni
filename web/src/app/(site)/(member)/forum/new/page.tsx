import Link from "next/link";
import { redirect } from "next/navigation";
import { eq } from "drizzle-orm";
import { getDb, schema } from "@/db";
import { requireUser } from "@/lib/auth";
import { NewTopicForm } from "../ForumClient";

export const metadata = { title: "New Topic" };

export default async function NewTopicPage({ searchParams }: { searchParams: Promise<{ category?: string }> }) {
  await requireUser();
  const id = Number((await searchParams).category ?? 0) || 0;
  const db = await getDb();
  const [cat] = await db.select().from(schema.forumCategories).where(eq(schema.forumCategories.id, id)).limit(1);
  if (!cat) redirect("/forum");
  return (
    <>
      <nav aria-label="breadcrumb">
        <ol className="breadcrumb small mb-2">
          <li className="breadcrumb-item"><Link href="/forum">Forum</Link></li>
          <li className="breadcrumb-item"><Link href={`/forum/category/${cat.id}`}>{cat.name}</Link></li>
          <li className="breadcrumb-item active">New Topic</li>
        </ol>
      </nav>
      <h3 className="fw-bold mb-4"><i className="bi bi-plus-square me-2 text-primary" />Start a New Topic</h3>
      <div className="card shadow-sm" style={{ maxWidth: 820 }}>
        <div className="card-body">
          <NewTopicForm categoryId={cat.id} />
        </div>
      </div>
    </>
  );
}
