"use client";

import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { timeAgo } from "@/lib/format";
import type { PlatformUser } from "@/lib/types";
import { Avatar } from "@/components/avatar";
import { Pill } from "@/components/admin/kit";
import { Button } from "@/components/ui";

const ROLES: { value: PlatformUser["role"]; label: string }[] = [
  { value: "user", label: "Member" },
  { value: "operator", label: "Operator" },
  { value: "network_admin", label: "Administrator" },
];

/** One person, with the two things the platform owner can change: their role and whether they can sign in. */
export function UserRow({ user: initial }: { user: PlatformUser }) {
  const [user, setUser] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function update(body: Partial<Pick<PlatformUser, "role" | "suspended">>) {
    setBusy(true);
    setError(null);
    try {
      setUser((await request<{ data: PlatformUser }>(`/api/padmin/users/${user.id}`, { method: "PATCH", body })).data);
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setError((failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "That didn't save. Try again.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <li className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-5 py-3 last:border-b-0">
      <Avatar user={{ ...user, is_ai: false }} size={40} />
      <div className="min-w-0 flex-1 basis-56">
        <p className="flex flex-wrap items-center gap-x-2">
          <span className="truncate font-bold text-ink">{user.name}</span>
          <span className="truncate text-ink-3">@{user.username}</span>
          {user.suspended ? <Pill tone="bad">Suspended</Pill> : null}
        </p>
        <p className="truncate text-[0.9375rem] text-ink-2">
          {user.email}
          {user.email_verified ? "" : " (not confirmed)"}
        </p>
        {error ? (
          <p role="alert" className="mt-1 text-[0.875rem] text-danger">
            {error}
          </p>
        ) : null}
      </div>

      <p className="w-[170px] shrink-0 text-[0.875rem] text-ink-2">
        <span className="block truncate font-semibold text-ink">{user.network?.name ?? "No network"}</span>
        Joined {timeAgo(user.joined_at)}
      </p>

      <label className="sr-only" htmlFor={`role-${user.id}`}>
        Role of {user.name}
      </label>
      <select
        id={`role-${user.id}`}
        value={user.role}
        disabled={busy}
        onChange={(event) => update({ role: event.target.value as PlatformUser["role"] })}
        className="h-9 rounded-lg border border-ink/15 bg-bg px-2 text-[0.9375rem] text-ink focus:border-link focus:outline-none"
      >
        {ROLES.map((role) => (
          <option key={role.value} value={role.value}>
            {role.label}
          </option>
        ))}
      </select>

      <Button variant={user.suspended ? "outline" : "ghost"} size="sm" disabled={busy} onClick={() => update({ suspended: !user.suspended })} className="w-[104px]">
        {user.suspended ? "Reactivate" : "Suspend"}
      </Button>
    </li>
  );
}
