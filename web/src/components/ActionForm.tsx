"use client";
import { useActionState, useState } from "react";
import { ErrorList } from "./forms";

type State = { errors?: string[]; ok?: string };

/** A form bound to a server action, showing the action's error list above its fields. */
export function ActionForm({
  action,
  children,
  className,
  confirm,
}: {
  action: (s: State, fd: FormData) => Promise<State>;
  children: React.ReactNode;
  className?: string;
  confirm?: string;
}) {
  const [state, formAction] = useActionState<State, FormData>(action, {});
  return (
    <form
      action={formAction}
      className={className}
      onSubmit={confirm ? (e) => { if (!window.confirm(confirm)) e.preventDefault(); } : undefined}
    >
      <ErrorList errors={state.errors} />
      {children}
    </form>
  );
}

/** Plain button form for argument-less actions (remove photo, disable 2FA…), with an optional confirm prompt. */
export function ConfirmButtonForm({ action, confirm, className, children }: { action: () => Promise<void>; confirm?: string; className: string; children: React.ReactNode }) {
  return (
    <form action={action} onSubmit={confirm ? (e) => { if (!window.confirm(confirm)) e.preventDefault(); } : undefined}>
      <button type="submit" className={className}>
        {children}
      </button>
    </form>
  );
}

/** File input that previews the chosen image (or names a PDF) before upload — like main.js initFilePreview. */
export function FileWithPreview({ name, accept, maxMB, required, className = "form-control", previewStyle }: { name: string; accept: string; maxMB: number; required?: boolean; className?: string; previewStyle?: React.CSSProperties }) {
  const [preview, setPreview] = useState<{ kind: "img" | "pdf" | "err"; v: string } | null>(null);
  return (
    <>
      <input
        type="file"
        name={name}
        accept={accept}
        required={required}
        className={className}
        onChange={(e) => {
          const f = e.target.files?.[0];
          if (!f) return setPreview(null);
          if (f.size > maxMB * 1048576) {
            e.target.value = "";
            return setPreview({ kind: "err", v: `File too large (max ${maxMB} MB).` });
          }
          if (f.type === "application/pdf") return setPreview({ kind: "pdf", v: f.name });
          const r = new FileReader();
          r.onload = () => setPreview({ kind: "img", v: String(r.result) });
          r.readAsDataURL(f);
        }}
      />
      {preview?.kind === "err" && <p className="text-danger small mt-1">{preview.v}</p>}
      {preview?.kind === "pdf" && (
        <p className="text-success small mt-2">
          <i className="bi bi-file-earmark-pdf me-1" />
          {preview.v}
        </p>
      )}
      {preview?.kind === "img" && (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={preview.v} alt="" className="img-thumbnail mt-2" style={previewStyle ?? { maxHeight: 120 }} />
      )}
    </>
  );
}
