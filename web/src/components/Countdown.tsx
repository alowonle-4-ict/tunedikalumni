"use client";
import { useEffect, useState } from "react";

/** Live days/hours/mins/secs until the end of the expiry day (same as main.js initCountdown). */
export function Countdown({ expiry }: { expiry: string }) {
  const [now, setNow] = useState<number | null>(null);
  useEffect(() => {
    setNow(Date.now());
    const t = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(t);
  }, []);
  if (now === null) return <div className="countdown-wrapper" />;
  const diff = new Date(`${expiry}T23:59:59`).getTime() - now;
  if (diff <= 0) {
    return (
      <div className="countdown-wrapper">
        <span className="text-danger fw-bold">EXPIRED</span>
      </div>
    );
  }
  const parts: [number, string][] = [
    [Math.floor(diff / 86400000), "Days"],
    [Math.floor((diff % 86400000) / 3600000), "Hours"],
    [Math.floor((diff % 3600000) / 60000), "Mins"],
    [Math.floor((diff % 60000) / 1000), "Secs"],
  ];
  return (
    <div className="countdown-wrapper">
      {parts.map(([n, l]) => (
        <div className="countdown-box" key={l}>
          <div className="countdown-num">{String(n).padStart(2, "0")}</div>
          <div className="countdown-lbl">{l}</div>
        </div>
      ))}
    </div>
  );
}
