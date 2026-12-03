"use client";

import { useState, useTransition } from "react";
import { castVote } from "../election-actions";

type Cand = { id: number; name: string; manifesto: string | null; votes: number };

/** Candidate list with live vote shares and one-tap voting (elections.php + api/vote.php). */
export function CandidateList({ positionId, candidates: initial, showVotes, canVote, voted: initialVoted }: { positionId: number; candidates: Cand[]; showVotes: boolean; canVote: boolean; voted: boolean }) {
  const [cands, setCands] = useState(initial);
  const [voted, setVoted] = useState(initialVoted);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const [open, setOpen] = useState<number | null>(null);
  const [pending, start] = useTransition();
  const total = cands.reduce((a, c) => a + c.votes, 0);

  const vote = (c: Cand) => {
    if (!window.confirm(`You are about to vote for ${c.name}.\n\nThis action is irreversible. You can only vote once per position.`)) return;
    start(async () => {
      const r = await castVote(positionId, c.id);
      if (r.ok) {
        setVoted(true);
        setCands((xs) => xs.map((x) => ({ ...x, votes: r.candidates.find((y) => y.id === x.id)?.votes ?? x.votes })));
        setMsg({ ok: true, text: r.message });
      } else {
        if (r.error.includes("already voted")) setVoted(true);
        setMsg({ ok: false, text: r.error });
      }
    });
  };

  return (
    <div className="mb-3">
      <div className="text-muted mb-2" style={{ fontSize: ".75rem", textTransform: "uppercase", fontWeight: 600 }}>
        {canVote && !voted ? "Candidates — tap to vote" : "Candidates"}
      </div>
      {cands.map((c) => {
        const pct = total > 0 ? Math.round((c.votes / total) * 1000) / 10 : 0;
        return (
          <div key={c.id} className="py-2 border-bottom">
            <div className="d-flex align-items-center gap-2">
              <div className="flex-grow-1">
                <div className="fw-semibold small">{c.name}</div>
                {showVotes && (
                  <>
                    <div className="progress mt-1" style={{ height: 5 }}>
                      <div className="progress-bar" style={{ width: `${pct}%` }} />
                    </div>
                    <div className="text-muted" style={{ fontSize: ".7rem" }}>{c.votes.toLocaleString()} vote(s) ({pct}%)</div>
                  </>
                )}
              </div>
              {canVote && !voted && (
                <button type="button" className="btn btn-sm btn-outline-primary flex-shrink-0" disabled={pending} onClick={() => vote(c)}>
                  Vote
                </button>
              )}
              {c.manifesto && (
                <button type="button" className="btn btn-sm btn-outline-secondary flex-shrink-0" title="Manifesto" onClick={() => setOpen(open === c.id ? null : c.id)}>
                  <i className="bi bi-file-text" />
                </button>
              )}
            </div>
            {open === c.id && c.manifesto && (
              <div className="bg-light rounded p-2 mt-2 small" style={{ whiteSpace: "pre-wrap" }}>{c.manifesto}</div>
            )}
          </div>
        );
      })}
      {msg && <div className={`alert ${msg.ok ? "alert-success" : "alert-danger"} py-2 small mt-2 mb-0`}>{msg.text}</div>}
      {voted && !msg && (
        <div className="alert alert-success py-2 small mt-2 mb-0"><i className="bi bi-check-circle-fill me-1" />You have voted for this position.</div>
      )}
    </div>
  );
}
