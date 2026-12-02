"use client";

import { useState } from "react";

/** Campaign beneficiary: a member, a named project/cause, or the association in general. */
export function BeneficiaryFields({ members }: { members: { id: number; name: string }[] }) {
  const [type, setType] = useState("project");
  return (
    <div className="mb-2">
      <label className="form-label small fw-semibold">Beneficiary</label>
      <select name="beneficiary_type" className="form-select form-select-sm mb-2" value={type} onChange={(e) => setType(e.target.value)}>
        <option value="project">Project / cause</option>
        <option value="member">A member</option>
        <option value="general">General (the association)</option>
      </select>
      {type === "project" && <input type="text" name="beneficiary_name" className="form-control form-control-sm" maxLength={255} placeholder="e.g. School library renovation" />}
      {type === "member" && (
        <select name="beneficiary_user_id" className="form-select form-select-sm" required defaultValue="">
          <option value="" disabled>Select member…</option>
          {members.map((m) => (
            <option key={m.id} value={m.id}>{m.name}</option>
          ))}
        </select>
      )}
    </div>
  );
}
