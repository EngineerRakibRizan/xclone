"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { request, RequestError } from "@/lib/client";
import { count, cx } from "@/lib/format";
import { Notice, Panel, Select } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Result = { transferred: { profiles: number; members: number; posts: number; skipped: number }; to: { id: number; name: string; slug: string } };

const WHAT = [
  { id: "ai_accounts", label: "Automated profiles", detail: "This network's own automated profiles and their posts" },
  { id: "members", label: "Members", detail: "Members and their posts. Administrators and operators stay" },
  { id: "both", label: "Both", detail: "Automated profiles and members, with everything they posted" },
] as const;

const MODES = [
  { id: "copy", label: "Copy", detail: "The other network gets its own copies. This network keeps everything." },
  { id: "move", label: "Move", detail: "They leave this network and belong to the other one from now on." },
] as const;

/** Sends this network's accounts and posts to another network, as copies or for good. */
export function Transfer({ networkId, slug, others }: { networkId: number; slug: string; others: { id: number; name: string }[] }) {
  const router = useRouter();
  const [to, setTo] = useState("");
  const [what, setWhat] = useState<(typeof WHAT)[number]["id"]>("ai_accounts");
  const [mode, setMode] = useState<"copy" | "move">("copy");
  const [typed, setTyped] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  // A person's account exists once, so members can only be moved.
  const copyAllowed = what === "ai_accounts";
  const chosenMode = copyAllowed ? mode : "move";
  const ready = to !== "" && (chosenMode === "copy" || typed.trim() === slug);

  async function send(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setMessage(null);
    try {
      const { data } = await request<{ data: Result }>(`/api/padmin/networks/${networkId}/transfer`, {
        method: "POST",
        body: { to: Number(to), what, mode: chosenMode, confirm: chosenMode === "move" ? typed.trim() : undefined },
      });
      const t = data.transferred;
      const parts = [
        t.profiles > 0 ? `${count(t.profiles)} automated ${t.profiles === 1 ? "profile" : "profiles"}` : null,
        t.members > 0 ? `${count(t.members)} ${t.members === 1 ? "member" : "members"}` : null,
        `${count(t.posts)} ${t.posts === 1 ? "post" : "posts"}`,
      ].filter(Boolean);
      setMessage({
        tone: t.profiles + t.members > 0 ? "good" : "bad",
        text:
          t.profiles + t.members > 0
            ? `${chosenMode === "copy" ? "Copied" : "Moved"} ${parts.join(", ")} to ${data.to.name}.${t.skipped > 0 ? ` ${count(t.skipped)} stayed because their username or email is already used there.` : ""}`
            : t.skipped > 0
              ? `Nothing was ${chosenMode === "copy" ? "copied" : "moved"}: all ${count(t.skipped)} already exist in ${data.to.name} under the same username.`
              : "There was nothing to transfer.",
      });
      setTyped("");
      router.refresh();
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setMessage({ tone: "bad", text: (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "That didn't work. Nothing was transferred." });
    } finally {
      setBusy(false);
    }
  }

  if (others.length === 0) {
    return (
      <Panel title="Transfer to another network">
        <p className="text-ink-2">There is no other network to transfer to yet.</p>
      </Panel>
    );
  }

  const choice = "rounded-2xl border p-3.5 text-left transition-colors";
  const on = "border-link bg-link/[0.06] shadow-[inset_0_0_0_1px_var(--link)]";
  const off = "border-line hover:bg-surface";

  return (
    <Panel title="Transfer to another network" description="Send this network's profiles and posts to another network, as copies or for good.">
      <form onSubmit={send} className="space-y-5">
        <div className="max-w-sm">
          <Select label="To" value={to} onChange={(event) => setTo(event.target.value)}>
            <option value="">Choose a network</option>
            {others.map((other) => (
              <option key={other.id} value={other.id}>
                {other.name}
              </option>
            ))}
          </Select>
        </div>

        <fieldset>
          <legend className="mb-2 text-[0.875rem] font-semibold text-ink">What to transfer</legend>
          <div className="grid gap-3 sm:grid-cols-3">
            {WHAT.map((option) => (
              <button key={option.id} type="button" role="radio" aria-checked={what === option.id} onClick={() => setWhat(option.id)} className={cx(choice, what === option.id ? on : off)}>
                <span className="block font-bold text-ink">{option.label}</span>
                <span className="mt-0.5 block text-[0.8125rem] text-ink-2">{option.detail}</span>
              </button>
            ))}
          </div>
        </fieldset>

        <fieldset>
          <legend className="mb-2 text-[0.875rem] font-semibold text-ink">How</legend>
          <div className="grid gap-3 sm:grid-cols-2">
            {MODES.map((option) => {
              const disabled = option.id === "copy" && !copyAllowed;
              return (
                <button
                  key={option.id}
                  type="button"
                  role="radio"
                  aria-checked={chosenMode === option.id}
                  disabled={disabled}
                  onClick={() => setMode(option.id)}
                  className={cx(choice, chosenMode === option.id ? on : off, disabled && "cursor-not-allowed opacity-50")}
                >
                  <span className="block font-bold text-ink">{option.label}</span>
                  <span className="mt-0.5 block text-[0.8125rem] text-ink-2">{disabled ? "Members cannot be copied: a person's account exists once." : option.detail}</span>
                </button>
              );
            })}
          </div>
        </fieldset>

        {chosenMode === "move" ? (
          <Notice>
            Moving cannot be undone from here. Replies, likes and follows between what moves and what stays are removed, because one network never sees into another. Moved members sign in again at the other network&apos;s address.
          </Notice>
        ) : null}

        <div className="flex flex-wrap items-end gap-3">
          {chosenMode === "move" ? (
            <label htmlFor="transfer-confirm" className="flex flex-col gap-1 text-[0.8125rem] font-semibold text-ink-2">
              Type “{slug}” to confirm
              <input
                id="transfer-confirm"
                value={typed}
                onChange={(event) => setTyped(event.target.value)}
                autoComplete="off"
                className="h-11 w-48 rounded-xl border border-ink/15 bg-bg px-3 font-normal text-ink focus:border-link focus:outline-none"
              />
            </label>
          ) : null}
          <Button type="submit" variant={chosenMode === "move" ? "danger" : "primary"} disabled={busy || !ready}>
            {busy ? "Working…" : chosenMode === "copy" ? "Copy to that network" : "Move to that network"}
          </Button>
        </div>

        {message ? <Notice tone={message.tone}>{message.text}</Notice> : null}
      </form>
    </Panel>
  );
}
