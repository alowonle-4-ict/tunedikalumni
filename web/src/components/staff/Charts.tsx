"use client";
import { useEffect, useRef } from "react";
import { Chart, registerables, type ChartConfiguration } from "chart.js";

Chart.register(...registerables);

/** One Chart.js chart (same three charts as the PHP admin dashboard). */
export function ChartCanvas({ config, height = 220, maxWidth }: { config: ChartConfiguration; height?: number; maxWidth?: number }) {
  const ref = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    if (!ref.current) return;
    const chart = new Chart(ref.current, config);
    return () => chart.destroy();
  }, [config]);
  return <canvas ref={ref} height={height} style={maxWidth ? { maxWidth } : undefined} />;
}

export function RevenueChart({ labels, data }: { labels: string[]; data: number[] }) {
  return (
    <ChartCanvas
      config={{
        type: "bar",
        data: { labels, datasets: [{ label: "Revenue (₦)", data, backgroundColor: "rgba(25,135,84,.7)", borderColor: "#198754", borderWidth: 1, borderRadius: 4 }] },
        options: { scales: { y: { beginAtZero: true, ticks: { callback: (v) => "₦" + Number(v).toLocaleString() } } } },
      }}
    />
  );
}

export function NewMembersChart({ labels, data }: { labels: string[]; data: number[] }) {
  return (
    <ChartCanvas
      config={{
        type: "line",
        data: { labels, datasets: [{ label: "New Registrations", data, fill: true, tension: 0.4, backgroundColor: "rgba(13,110,253,.1)", borderColor: "#0d6efd", pointBackgroundColor: "#0d6efd" }] },
        options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } },
      }}
    />
  );
}

export function StatusChart({ active, expired, other }: { active: number; expired: number; other: number }) {
  return (
    <ChartCanvas
      maxWidth={280}
      config={{
        type: "doughnut",
        data: { labels: ["Active", "Expired", "Other"], datasets: [{ data: [active, expired, other], backgroundColor: ["#198754", "#dc3545", "#adb5bd"], borderWidth: 2 }] },
        options: { cutout: "65%" } as ChartConfiguration<"doughnut">["options"],
      }}
    />
  );
}
