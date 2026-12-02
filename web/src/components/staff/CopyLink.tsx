"use client";

import { useEffect, useState } from "react";

/** Shows a shareable link (built from the current site address) with a Copy button. */
export function CopyLink({ path }: { path: string }) {
  const [url, setUrl] = useState(path);
  const [copied, setCopied] = useState(false);
  useEffect(() => setUrl(`${window.location.origin}${path}`), [path]);
  return (
    <div className="input-group input-group-sm mt-3">
      <span className="input-group-text"><i className="bi bi-link-45deg" /></span>
      <input type="text" className="form-control" value={url} readOnly onFocus={(e) => e.target.select()} />
      <button
        type="button"
        className={`btn ${copied ? "btn-success" : "btn-outline-secondary"}`}
        onClick={async () => {
          await navigator.clipboard.writeText(url).catch(() => {});
          setCopied(true);
          setTimeout(() => setCopied(false), 1500);
        }}
      >
        <i className={`bi ${copied ? "bi-check2" : "bi-clipboard"} me-1`} />
        {copied ? "Copied" : "Copy"}
      </button>
      <a href={path} target="_blank" rel="noopener" className="btn btn-outline-primary"><i className="bi bi-box-arrow-up-right" /></a>
    </div>
  );
}
