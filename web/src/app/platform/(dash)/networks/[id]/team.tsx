"use client";

import { useEffect, useState } from "react";
import { request, RequestError } from "@/lib/client";
import type { NetworkStaff } from "@/lib/types";
import { Input, Notice, Panel, Pill, Select } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Role = "network_admin" | "operator" | "user";

const ROLES: { value: Role; label: string }[] = [
  { value: "network_admin", label: "Administrator" },
  { value: "operator", label: "Operator" },
  { value: "user", label: "Remove from the team" },
];

/**
 * The business's team, as the platform owner sees and sets it. An
 * administrator runs everything in the network's own dashboard; an operator
 * answers members, publishes for the business and moderates.
 */
export function Team({ networkId }: { networkId: number }) {
  const base = `/api/padmin/networks/${networkId}/staff`;
  const [team, setTeam] = useState<NetworkStaff["staff"] | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  useEffect(() => {
    request<{ data: NetworkStaff }>(base)
      .then((result) => setTeam(result.data.staff))
      .catch(() => setTeam([]));
  }, [base]);

  async function run(done: string, call: () => Promise<{ data: NetworkStaff }>) {
    setBusy(true);
    setMessage(null);
    try {
      setTeam((await call()).data.staff);
      setMessage({ tone: "good", text: done });
      return true;
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setMessage({ tone: "bad", text: (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "That didn't work. Try again." });
      return false;
    } finally {
      setBusy(false);
    }
  }

  return (
    <Panel title="Team" description="The business's own people. Administrators run the whole network dashboard; operators answer members, publish for the business and moderate. Neither can see any other network.">
      {team === null ? (
        <div className="skeleton mb-4 h-16 rounded-xl" />
      ) : team.length === 0 ? (
        <p className="mb-4 text-ink-2">Nobody yet. Invite the business owner below.</p>
      ) : (
        <ul className="mb-5 divide-y divide-line">
          {team.map((person) => (
            <li key={person.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 first:pt-0">
              <span className="min-w-0 flex-1 basis-44">
                <span className="flex items-center gap-2">
                  <span className="truncate font-semibold text-ink">{person.name}</span>
                  {person.pending ? <Pill>Invited</Pill> : null}
                  {person.suspended ? <Pill tone="bad">Suspended</Pill> : null}
                </span>
                <span className="block truncate text-[0.9375rem] text-ink-3">{person.email}</span>
              </span>
              <select
                aria-label={`Role of ${person.name}`}
                value={person.role}
                disabled={busy}
                onChange={(event) => {
                  const role = event.target.value as Role;
                  run(role === "user" ? `${person.name} is no longer on the team.` : "Role changed.", () => request(`${base}/${person.id}`, { method: "PATCH", body: { role } }));
                }}
                className="h-9 rounded-full border border-ink/15 bg-bg px-3 text-[0.9375rem] text-ink focus:border-link focus:outline-none"
              >
                {ROLES.map((role) => (
                  <option key={role.value} value={role.value}>
                    {role.label}
                  </option>
                ))}
              </select>
            </li>
          ))}
        </ul>
      )}

      <form
        className="grid gap-3 sm:grid-cols-2 sm:items-end"
        onSubmit={async (event) => {
          event.preventDefault();
          const form = event.currentTarget;
          const data = new FormData(form);
          const sent = await run("Invitation sent. They choose a password from the email.", () =>
            request(base, { method: "POST", body: { email: data.get("email"), name: data.get("name") || undefined, role: data.get("role") } }),
          );
          if (sent) form.reset();
        }}
      >
        <Input label="Invite by email" name="email" type="email" required placeholder="name@business.com" />
        <Input label="Name" name="name" maxLength={50} placeholder="Optional" />
        <Select label="As" name="role" defaultValue="network_admin">
          <option value="network_admin">Administrator</option>
          <option value="operator">Operator</option>
        </Select>
        <Button type="submit" variant="outline" className="!h-11 sm:justify-self-start" disabled={busy}>
          Send invitation
        </Button>
      </form>

      {message ? (
        <div className="mt-4">
          <Notice tone={message.tone}>{message.text}</Notice>
        </div>
      ) : null}
    </Panel>
  );
}
