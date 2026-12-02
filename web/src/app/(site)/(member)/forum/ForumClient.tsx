"use client";

import { useActionState, useEffect, useState, useTransition } from "react";
import { ErrorList, SubmitButton } from "@/components/forms";
import { newTopicAction, recordTopicView, toggleLikeAction, type ForumState } from "../community-actions";

/** Post text with links made clickable and line breaks kept (PHP formatPostBody). */
export function PostBody({ text, className }: { text: string; className?: string }) {
  const parts = text.split(/(https?:\/\/[^\s<>"']{4,})/gi);
  return (
    <div className={className} style={{ whiteSpace: "pre-wrap", wordBreak: "break-word" }}>
      {parts.map((p, i) =>
        i % 2 === 1 ? (
          <a key={i} href={p} target="_blank" rel="noopener noreferrer nofollow" className="forum-link">
            {p}
          </a>
        ) : (
          p
        ),
      )}
    </div>
  );
}

export function ViewCounter({ topicId }: { topicId: number }) {
  useEffect(() => {
    recordTopicView(topicId).catch(() => {});
  }, [topicId]);
  return null;
}

export function LikeButton({ postId, liked: initialLiked, count: initialCount, disabled }: { postId: number; liked: boolean; count: number; disabled?: boolean }) {
  const [state, setState] = useState({ liked: initialLiked, count: initialCount });
  const [pending, start] = useTransition();
  return (
    <button
      type="button"
      className={`btn btn-sm ${state.liked ? "btn-primary" : "btn-outline-primary"}`}
      disabled={disabled || pending}
      onClick={() =>
        start(async () => {
          const r = await toggleLikeAction(postId);
          if ("liked" in r) setState(r);
        })
      }
    >
      <i className={`bi ${state.liked ? "bi-hand-thumbs-up-fill" : "bi-hand-thumbs-up"} me-1`} />
      {state.count > 0 ? state.count : "Like"}
    </button>
  );
}

/** Quote buttons talk to the reply form through a window event. */
export function QuoteButton({ postId, author, body }: { postId: number; author: string; body: string }) {
  return (
    <button
      type="button"
      className="btn btn-sm btn-outline-secondary"
      onClick={() => {
        window.dispatchEvent(new CustomEvent("forum-quote", { detail: { postId, author, body: body.length > 300 ? `${body.slice(0, 300)}…` : body } }));
        document.getElementById("reply-form")?.scrollIntoView({ behavior: "smooth" });
      }}
    >
      <i className="bi bi-quote me-1" />
      Quote
    </button>
  );
}

export function ReplyForm({ action, topicId, page, locked }: { action: (fd: FormData) => Promise<void>; topicId: number; page: number; locked: boolean }) {
  const [quote, setQuote] = useState<{ postId: number; author: string; body: string } | null>(null);
  useEffect(() => {
    const on = (e: Event) => setQuote((e as CustomEvent).detail);
    window.addEventListener("forum-quote", on);
    return () => window.removeEventListener("forum-quote", on);
  }, []);
  return (
    <form action={action} id="reply-form">
      <input type="hidden" name="action" value="reply" />
      <input type="hidden" name="topic_id" value={topicId} />
      <input type="hidden" name="page" value={page} />
      <input type="hidden" name="quote_post_id" value={quote?.postId ?? ""} />
      {quote && (
        <div className="quote-block mb-3 d-flex justify-content-between">
          <div>
            <div className="small fw-semibold text-muted mb-1">
              <i className="bi bi-quote me-1" />
              {quote.author} wrote:
            </div>
            <div style={{ fontSize: ".9rem", whiteSpace: "pre-wrap" }}>{quote.body}</div>
          </div>
          <button type="button" className="btn-close btn-sm ms-2" onClick={() => setQuote(null)} aria-label="Remove quote" />
        </div>
      )}
      <textarea name="body" className="form-control mb-3" rows={5} required placeholder={locked ? "This topic is locked (admins can still reply)." : "Write your reply…"} />
      <SubmitButton icon="bi-reply" className="btn btn-primary">Post Reply</SubmitButton>
    </form>
  );
}

export function EditPost({ action, topicId, postId, page, body }: { action: (fd: FormData) => Promise<void>; topicId: number; postId: number; page: number; body: string }) {
  const [open, setOpen] = useState(false);
  if (!open)
    return (
      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setOpen(true)}>
        <i className="bi bi-pencil me-1" />
        Edit
      </button>
    );
  return (
    <form action={action} className="w-100 mt-2">
      <input type="hidden" name="action" value="edit_post" />
      <input type="hidden" name="topic_id" value={topicId} />
      <input type="hidden" name="post_id" value={postId} />
      <input type="hidden" name="page" value={page} />
      <textarea name="body" className="form-control mb-2" rows={5} defaultValue={body} required />
      <div className="d-flex gap-2">
        <SubmitButton icon="bi-check2" className="btn btn-sm btn-primary">Save</SubmitButton>
        <button type="button" className="btn btn-sm btn-light" onClick={() => setOpen(false)}>Cancel</button>
      </div>
    </form>
  );
}

export function NewTopicForm({ categoryId }: { categoryId: number }) {
  const [state, formAction] = useActionState<ForumState, FormData>(newTopicAction, {});
  return (
    <form action={formAction}>
      <ErrorList errors={state.errors} />
      <input type="hidden" name="category_id" value={categoryId} />
      <div className="mb-3">
        <label className="form-label fw-semibold">Title</label>
        <input type="text" name="title" className="form-control" minLength={5} maxLength={255} required placeholder="What would you like to discuss?" />
      </div>
      <div className="mb-3">
        <label className="form-label fw-semibold">Message</label>
        <textarea name="body" className="form-control" rows={8} minLength={10} required />
        <div className="form-text">Links are made clickable automatically.</div>
      </div>
      <SubmitButton icon="bi-send" className="btn btn-primary">Post Topic</SubmitButton>
    </form>
  );
}
