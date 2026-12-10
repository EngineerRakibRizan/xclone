"use client";

import { useState } from "react";
import { x, RequestError } from "@/lib/client";
import type { Member } from "@/lib/types";
import { Pill } from "@/components/admin/kit";
import { Button } from "@/components/ui";

const ROLES: { value: Member["role"]; label: string }[] = [
  { value: "user", label: "Member" },
  { value: "operator", label: "Operator" },
  { value: "network_admin", label: "Administrator" },
];

export function MemberRow({ member: initial, isSelf, canAssignRoles }: { member: Member; isSelf: boolean; canAssignRoles: boolean }) {
  const [member, setMember] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function update(body: Partial<Pick<Member, "role" | "suspended">>) {
    setBusy(true);
    setError(null);
    try {
      setMember((await x<{ data: Member }>(`/manage/members/${member.id}`, { method: "PATCH", body })).data);
    } catch (caught) {
      setError(caught instanceof RequestError ? caught.message : "That didn't save. Try again.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <li className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-5 py-3 last:border-b-0">
      <div className="min-w-0 flex-1 basis-56">
        <p className="flex items-center gap-2">
          <span className="truncate font-bold text-ink">{member.name}</span>
          <span className="truncate text-ink-3">@{member.username}</span>
          {member.suspended ? <Pill tone="bad">Suspended</Pill> : null}
        </p>
        <p className="truncate text-[0.9375rem] text-ink-2">
          {member.email}
          {member.email_verified ? "" : " (not confirmed)"}
        </p>
        {error ? <p role="alert" className="mt-1 text-[0.875rem] text-danger">{error}</p> : null}
      </div>

      {isSelf ? (
        <span className="text-[0.9375rem] text-ink-3">This is you</span>
      ) : !canAssignRoles ? (
        // An operator can suspend members, not colleagues, and cannot change roles.
        <>
          <span className="text-[0.9375rem] text-ink-3">{ROLES.find((role) => role.value === member.role)?.label}</span>
          {member.role === "user" ? (
            <Button variant={member.suspended ? "outline" : "danger"} size="sm" disabled={busy} onClick={() => update({ suspended: !member.suspended })}>
              {member.suspended ? "Lift suspension" : "Suspend"}
            </Button>
          ) : null}
        </>
      ) : (
        <>
          <select
            aria-label={`Role of ${member.name}`}
            value={member.role}
            disabled={busy}
            onChange={(event) => update({ role: event.target.value as Member["role"] })}
            className="h-9 rounded-full border border-ink/15 bg-bg px-3 text-[0.9375rem] text-ink focus:border-link focus:outline-none"
          >
            {ROLES.map((role) => (
              <option key={role.value} value={role.value}>
                {role.label}
              </option>
            ))}
          </select>
          <Button variant={member.suspended ? "outline" : "danger"} size="sm" disabled={busy} onClick={() => update({ suspended: !member.suspended })}>
            {member.suspended ? "Lift suspension" : "Suspend"}
          </Button>
        </>
      )}
    </li>
  );
}
