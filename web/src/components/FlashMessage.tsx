"use client";
import { useEffect } from "react";

const ICONS: Record<string, string> = {
  success: "bi-check-circle-fill",
  info: "bi-info-circle-fill",
  warning: "bi-exclamation-triangle-fill",
  danger: "bi-x-circle-fill",
};

/** Shows a one-time message, then clears the cookie so it does not reappear. */
export function FlashMessage({ type, message }: { type: string; message: string }) {
  useEffect(() => {
    document.cookie = "tunedik_flash=; Max-Age=0; path=/";
    // A successful form inside a Bootstrap modal redirects without closing it; tidy up what the modal left behind.
    document.querySelectorAll(".modal-backdrop").forEach((el) => el.remove());
    document.body.classList.remove("modal-open");
    document.body.style.removeProperty("overflow");
    document.body.style.removeProperty("padding-right");
  }, [message]);
  return (
    <div className={`alert alert-${type} alert-dismissible fade show d-flex align-items-start gap-2`} role="alert">
      <i className={`bi ${ICONS[type] ?? ICONS.info} mt-1`} />
      <div className="flex-grow-1">{message}</div>
      <button type="button" className="btn-close" data-bs-dismiss="alert" aria-label="Close" />
    </div>
  );
}
