"use client";

import { useEffect, useState } from "react";
import { Dices, Eye, EyeOff, KeyRound } from "lucide-react";
import { request, RequestError } from "@/lib/client";
import type { NetworkStaff } from "@/lib/types";
import { Input, Notice, Panel, Pill, Select } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Role = "network_admin" | "operator" | "user";

/** A password that is easy to read out or paste: no look-alike characters. */
function suggestPassword(): string {
  const letters = "abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789";
  const picks = new Uint32Array(14);
  crypto.getRandomValues(picks);
  return Array.from(picks, (n) => letters[n % letters.length]).join("");
}

/** A password box the owner can see into, with a button that fills in a strong one. */
function PasswordBox({ value, onChange, label, hint, required = false }: { value: string; onChange: (next: string) => void; label: string; hint?: string; required?: boolean }) {
  const [shown, setShown] = useState(false);
  const id = `pw-${label.toLowerCase().replace(/[^a-z]+/g, "-")}`;

  return (
    <div>
      <label htmlFor={id} className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
        {label}
      </label>
      <div className="flex h-11 items-center rounded-xl border border-ink/15 bg-bg focus-within:border-link">
        <input
          id={id}
          type={shown ? "text" : "password"}
          value={value}
          onChange={(event) => onChange(event.target.value)}
          required={required}
          minLength={8}
          maxLength={200}
          autoComplete="new-password"
          className="h-full w-full min-w-0 rounded-xl bg-transparent pl-3.5 text-ink placeholder:text-ink-3 focus:outline-none"
        />
        <button type="button" onClick={() => setShown((now) => !now)} aria-label={shown ? "Hide password" : "Show password"} aria-pressed={shown} className="flex size-9 shrink-0 items-center justify-center rounded-lg text-ink-3 hover:bg-ink/[0.06] hover:text-ink">
          {shown ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
        </button>
        <button
          type="button"
          onClick={() => {
            onChange(suggestPassword());
            setShown(true);
          }}
          aria-label="Suggest a strong password"
          title="Suggest a strong password"
          className="mr-1 flex size-9 shrink-0 items-center justify-center rounded-lg text-ink-3 hover:bg-ink/[0.06] hover:text-ink"
        >
          <Dices size={18} aria-hidden="true" />
        </button>
      </div>
      {hint ? <p className="mt-1.5 text-[0.875rem] text-ink-3">{hint}</p> : null}
    </div>
  );
}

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
  // Whose password is being set, and what has been typed for it.
  const [editing, setEditing] = useState<number | null>(null);
  const [password, setPassword] = useState("");
  const [invitePassword, setInvitePassword] = useState("");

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
              <button
                type="button"
                disabled={busy}
                onClick={() => {
                  setPassword("");
                  setEditing(editing === person.id ? null : person.id);
                }}
                aria-expanded={editing === person.id}
                className="flex h-9 items-center gap-1.5 rounded-full border border-ink/15 px-3 text-[0.9375rem] font-semibold text-ink hover:bg-ink/[0.05]"
              >
                <KeyRound size={15} aria-hidden="true" /> Set password
              </button>
              {editing === person.id ? (
                <form
                  className="grid w-full gap-3 rounded-xl bg-surface p-3"
                  onSubmit={async (event) => {
                    event.preventDefault();
                    const saved = await run(`${person.name} now signs in with the new password. Their other sessions were signed out.`, () =>
                      request(`${base}/${person.id}/password`, { method: "PUT", body: { password } }),
                    );
                    if (saved) {
                      setEditing(null);
                      setPassword("");
                    }
                  }}
                >
                  <PasswordBox label={`New password for ${person.name}`} value={password} onChange={setPassword} required hint="At least 8 characters. It is not emailed: pass it on yourself." />
                  <span className="flex gap-2">
                    <Button type="submit" className="!h-11" disabled={busy || password.length < 8}>
                      Save
                    </Button>
                    <Button variant="ghost" className="!h-11" onClick={() => setEditing(null)} disabled={busy}>
                      Cancel
                    </Button>
                  </span>
                </form>
              ) : null}
            </li>
          ))}
        </ul>
      )}

      <h3 className="mb-3 border-t border-line pt-4 font-bold text-ink">Add someone</h3>
      <form
        className="grid grid-cols-2 gap-3"
        onSubmit={async (event) => {
          event.preventDefault();
          const form = event.currentTarget;
          const data = new FormData(form);
          const sent = await run(invitePassword ? "Added. They can sign in now with the password you set." : "Invitation sent. They choose a password from the email.", () =>
            request(base, { method: "POST", body: { email: data.get("email"), name: data.get("name") || undefined, role: data.get("role"), password: invitePassword || undefined } }),
          );
          if (sent) {
            form.reset();
            setInvitePassword("");
          }
        }}
      >
        <Input label="Email" name="email" type="email" required placeholder="name@business.com" />
        <Input label="Name" name="name" maxLength={50} placeholder="Optional" />
        <div className="col-span-2">
          <Select label="As" name="role" defaultValue="network_admin">
            <option value="network_admin">Administrator</option>
            <option value="operator">Operator</option>
          </Select>
        </div>
        <div className="col-span-2">
          <PasswordBox label="Password" value={invitePassword} onChange={setInvitePassword} hint="Optional. Set one and they can sign in straight away. Leave it empty and they are emailed a link to choose their own." />
        </div>
        <Button type="submit" variant="outline" className="col-span-2 !h-11 justify-self-start" disabled={busy || (invitePassword !== "" && invitePassword.length < 8)}>
          {invitePassword ? "Add to the team" : "Send invitation"}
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
