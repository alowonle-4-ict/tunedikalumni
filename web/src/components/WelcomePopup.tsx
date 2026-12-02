"use client";
import Link from "next/link";
import { useEffect, useRef } from "react";

type BsModal = { show: () => void };
declare global {
  interface Window {
    bootstrap?: { Modal: new (el: Element) => BsModal };
  }
}

/** First-visit welcome popup for guests; shown once per message text (remembered in localStorage). */
export function WelcomePopup({ storageKey, title, content }: { storageKey: string; title: string; content: string }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (localStorage.getItem(storageKey)) return;
    const el = ref.current;
    let tries = 0;
    const open = () => {
      if (!el) return;
      if (!window.bootstrap) {
        if (tries++ < 50) setTimeout(open, 100);
        return;
      }
      new window.bootstrap.Modal(el).show();
      el.addEventListener("hidden.bs.modal", () => localStorage.setItem(storageKey, "1"), { once: true });
    };
    open();
  }, [storageKey]);
  return (
    <div className="modal fade" ref={ref} tabIndex={-1} aria-hidden="true">
      <div className="modal-dialog modal-dialog-centered">
        <div className="modal-content">
          <div className="modal-header">
            <h5 className="modal-title fw-bold">{title}</h5>
            <button type="button" className="btn-close" data-bs-dismiss="modal" aria-label="Close" />
          </div>
          <div className="modal-body">
            <p className="mb-0" style={{ whiteSpace: "pre-line" }}>{content}</p>
          </div>
          <div className="modal-footer">
            <button type="button" className="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <Link href="/register" className="btn btn-warning fw-bold"><i className="bi bi-person-plus me-2" />Register Now</Link>
          </div>
        </div>
      </div>
    </div>
  );
}
