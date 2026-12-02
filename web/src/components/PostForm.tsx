"use client";

/**
 * A small form posting straight to a server action (hidden fields + buttons as children),
 * with an optional "Are you sure?" prompt — the PHP pages' inline POST forms.
 */
export function PostForm({
  action,
  confirm,
  className,
  children,
}: {
  action: (fd: FormData) => Promise<void>;
  confirm?: string;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <form action={action} className={className} onSubmit={confirm ? (e) => { if (!window.confirm(confirm)) e.preventDefault(); } : undefined}>
      {children}
    </form>
  );
}
