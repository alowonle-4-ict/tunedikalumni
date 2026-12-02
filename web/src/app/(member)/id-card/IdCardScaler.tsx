"use client";
import { useEffect, useRef } from "react";

/** Scales the 323×204 px cards to fit the screen (same maths as resizeCards() in the PHP page). */
export function IdCardScaler({ children }: { children: React.ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const resize = () => {
      const stage = ref.current;
      if (!stage) return;
      const sc = Math.max(0.55, Math.min(1.78, (stage.clientWidth - 32) / 323));
      const addW = Math.round(323 * (sc - 1));
      const addH = Math.round(204 * (sc - 1));
      stage.querySelectorAll<HTMLElement>(".id-card").forEach((card) => {
        card.style.transformOrigin = "top left";
        card.style.transform = `scale(${sc})`;
        card.style.marginRight = `${addW}px`;
        card.style.marginBottom = `${addH + 20}px`;
      });
      stage.style.gap = "0";
    };
    resize();
    window.addEventListener("resize", resize);
    return () => window.removeEventListener("resize", resize);
  }, []);
  return (
    <div id="card-stage" ref={ref}>
      {children}
    </div>
  );
}
