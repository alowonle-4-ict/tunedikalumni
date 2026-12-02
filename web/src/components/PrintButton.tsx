"use client";

export function PrintButton({ className, label, icon }: { className: string; label: string; icon?: string }) {
  return (
    <button type="button" className={className} onClick={() => window.print()}>
      {icon && <i className={`bi ${icon} me-2`} />}
      {label}
    </button>
  );
}
