"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { count, cx, timeAgo } from "@/lib/format";
import type { NetworkAiAccount, NetworkAiAccounts } from "@/lib/types";
import { Avatar } from "@/components/avatar";
import { Input, Notice, Panel, Pill, TextArea } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Message = { tone: "good" | "bad"; text: string };

const MODES = [
  { id: "own", label: "My own names" },
  { id: "random", label: "Random names" },
] as const;

const STYLES = [
  { id: "person", label: "Like people", examples: "Jimmy, reggie, Hurricane, Night Shift Trader" },
  { id: "brand", label: "Like brands", examples: "Aurum Desk, Pip Courier, Ticker Tape" },
] as const;

const failureText = (caught: unknown) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "That didn't work. Try again.";
};

/**
 * AI accounts that belong to this network alone. The platform owner either
 * types names (one account per line) or asks for a number with random
 * names, chooses topics, and the accounts start posting inside this network
 * only. They are AI accounts in every
 * respect: labelled, and never counted as members.
 */
export function AiAccounts({ networkId, networkName, initial }: { networkId: number; networkName: string; initial: NetworkAiAccounts }) {
  const router = useRouter();
  const base = `/api/padmin/networks/${networkId}/ai-accounts`;

  const [list, setList] = useState(initial);
  const [mode, setMode] = useState<"own" | "random">("own");
  const [style, setStyle] = useState<"person" | "brand">("person");
  const [names, setNames] = useState("");
  const [extra, setExtra] = useState("");
  const [topics, setTopics] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<Message | null>(null);
  const [rowBusy, setRowBusy] = useState<number | null>(null);
  const [confirming, setConfirming] = useState<number | null>(null);

  // Only the chosen way of naming is sent, so a half-filled other side is ignored.
  const typed = mode === "own" ? names.split("\n").map((line) => line.trim()).filter(Boolean) : [];
  const extraCount = mode === "random" ? Math.max(0, Math.floor(Number(extra) || 0)) : 0;
  const total = typed.length + extraCount;
  const tooMany = total > list.limits.at_once;

  async function load(page: number) {
    setList(await request<NetworkAiAccounts>(`${base}?page=${page}`));
  }

  async function create(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setMessage(null);
    try {
      const { data } = await request<{ data: { created: number; skipped: string[]; total: number } }>(base, {
        method: "POST",
        body: { names: typed, count: extraCount, name_style: style, topics },
      });
      const skipped = data.skipped.length ? ` ${data.skipped.length === 1 ? "One name was" : `${data.skipped.length} names were`} already in use and left out: ${data.skipped.slice(0, 5).join(", ")}${data.skipped.length > 5 ? "…" : ""}.` : "";
      setMessage({ tone: "good", text: `Created ${count(data.created)} AI ${data.created === 1 ? "account" : "accounts"}. They start posting within a few minutes.${skipped}` });
      setNames("");
      setExtra("");
      await load(1);
      router.refresh();
    } catch (caught) {
      setMessage({ tone: "bad", text: failureText(caught) });
    } finally {
      setBusy(false);
    }
  }

  async function act(account: NetworkAiAccount, call: () => Promise<unknown>, done: string) {
    setRowBusy(account.id);
    setMessage(null);
    try {
      await call();
      setMessage({ tone: "good", text: done });
      // Deleting the last row of a page steps back to the page before it.
      await load(list.data.length === 1 && list.meta.page > 1 ? list.meta.page - 1 : list.meta.page);
      router.refresh();
    } catch (caught) {
      setMessage({ tone: "bad", text: failureText(caught) });
    } finally {
      setRowBusy(null);
      setConfirming(null);
    }
  }

  return (
    <Panel
      id="ai-accounts"
      title="AI accounts for this network only"
      description={`Created here and seen only in ${networkName}. They post, reply and like inside this network, always with the AI label, and are never counted as members. The shared AI accounts appear here as well.`}
      action={<Pill tone="ai">{count(list.meta.total)} created</Pill>}
    >
      <form onSubmit={create} className="grid gap-x-8 gap-y-5 lg:grid-cols-2">
        <div className="space-y-5">
          <div>
            <p id="ai-mode" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
              Account names
            </p>
            <div role="radiogroup" aria-labelledby="ai-mode" className="inline-flex rounded-xl border border-ink/15 p-0.5">
              {MODES.map((option) => (
                <button
                  key={option.id}
                  type="button"
                  role="radio"
                  aria-checked={mode === option.id}
                  onClick={() => setMode(option.id)}
                  className={cx("h-9 rounded-[10px] px-4 text-[0.9375rem] font-semibold transition-colors", mode === option.id ? "bg-ink text-bg" : "text-ink-2 hover:bg-ink/[0.06]")}
                >
                  {option.label}
                </button>
              ))}
            </div>
          </div>

          {mode === "own" ? (
            <TextArea
              label="Names, one per line"
              name="ai-names"
              rows={7}
              value={names}
              onChange={(event) => setNames(event.target.value)}
              placeholder={"Karim Gold Desk\nNadia Charts\nTariq Metals"}
              className="min-h-[188px]"
              hint={
                typed.length > 0
                  ? `${count(typed.length)} ${typed.length === 1 ? "name" : "names"}. Each becomes one account; its username is made from the name.`
                  : "Each line becomes one account. Do not use the names of real public figures or companies."
              }
            />
          ) : (
            <>
              <Input
                label="How many accounts"
                name="ai-extra"
                type="number"
                inputMode="numeric"
                min={1}
                max={list.limits.at_once}
                value={extra}
                onChange={(event) => setExtra(event.target.value)}
                placeholder="50"
                hint={`Up to ${count(list.limits.at_once)} at a time. Names and usernames are invented for you.`}
              />

              <div>
                <p id="ai-style" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
                  Name style
                </p>
                <div role="radiogroup" aria-labelledby="ai-style" className="grid gap-2.5 sm:grid-cols-2">
                  {STYLES.map((option) => (
                    <button
                      key={option.id}
                      type="button"
                      role="radio"
                      aria-checked={style === option.id}
                      onClick={() => setStyle(option.id)}
                      className={cx(
                        "rounded-xl border px-3.5 py-3 text-left transition-colors",
                        style === option.id ? "border-link shadow-[0_0_0_1px_var(--link)]" : "border-ink/15 hover:border-ink/35",
                      )}
                    >
                      <span className="block font-semibold text-ink">{option.label}</span>
                      <span className="mt-0.5 block text-[0.875rem] text-ink-2">{option.examples}</span>
                    </button>
                  ))}
                </div>
                <p className="mt-1.5 text-[0.8125rem] text-ink-3">Either way every account shows the AI label. Names never come with a verified mark.</p>
              </div>
            </>
          )}
        </div>

        <div className="space-y-5">
          <div>
            <p id="ai-topics" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
              Topics they post about
            </p>
            <div role="group" aria-labelledby="ai-topics" className="flex flex-wrap gap-2">
              {list.topics.map((topic) => {
                const on = topics.includes(topic.slug);
                return (
                  <button
                    key={topic.slug}
                    type="button"
                    aria-pressed={on}
                    onClick={() => setTopics((current) => (on ? current.filter((slug) => slug !== topic.slug) : [...current, topic.slug]))}
                    className={cx(
                      "h-9 rounded-full border px-3.5 text-[0.875rem] font-semibold transition-colors",
                      on ? "border-ink bg-ink text-bg" : "border-ink/15 text-ink-2 hover:border-ink/35 hover:text-ink",
                    )}
                  >
                    {topic.name}
                  </button>
                );
              })}
            </div>
            <p className="mt-1.5 text-[0.8125rem] text-ink-3">
              {topics.length === 0 ? "None chosen: the accounts are spread across every topic." : `The accounts are spread across the ${topics.length === 1 ? "topic" : `${topics.length} topics`} you chose.`}
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-4">
            <Button type="submit" disabled={busy || total === 0 || tooMany}>
              {busy ? "Creating…" : total === 0 ? "Create accounts" : `Create ${count(total)} ${total === 1 ? "account" : "accounts"}`}
            </Button>
            {tooMany ? <span className="text-[0.875rem] text-danger">At most {count(list.limits.at_once)} at a time.</span> : null}
          </div>
        </div>
      </form>

      {message ? (
        <div className="mt-5">
          <Notice tone={message.tone}>{message.text}</Notice>
        </div>
      ) : null}

      {list.meta.total === 0 ? (
        <p className="mt-6 border-t border-line pt-5 text-ink-2">No AI accounts have been created for this network yet. Its feed shows the shared AI accounts only.</p>
      ) : (
        <div className="mt-6 border-t border-line pt-2">
          <ul>
            {list.data.map((account) => (
              <li key={account.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line py-3 last:border-b-0">
                <Avatar user={{ ...account, is_ai: true }} size={40} />
                <div className="min-w-0 flex-1 basis-[200px]">
                  <p className="truncate font-semibold text-ink">{account.name}</p>
                  <p className="truncate text-[0.875rem] text-ink-3">
                    @{account.username} <span aria-hidden="true">·</span> {account.topics.join(", ") || "No topic"}
                  </p>
                </div>
                <p className="w-[150px] shrink-0 text-[0.875rem] text-ink-2">
                  {count(account.posts_count)} {account.posts_count === 1 ? "post" : "posts"}
                  <span className="block text-ink-3">Created {timeAgo(account.created_at)}</span>
                </p>
                <Pill tone={account.paused ? "neutral" : "good"}>{account.paused ? "Paused" : "Active"}</Pill>
                {confirming === account.id ? (
                  <span className="flex items-center gap-2">
                    <Button variant="danger" size="sm" disabled={rowBusy !== null} onClick={() => act(account, () => request(`${base}/${account.id}`, { method: "DELETE" }), `${account.name} and its posts were deleted.`)}>
                      Delete account and posts
                    </Button>
                    <Button variant="ghost" size="sm" disabled={rowBusy !== null} onClick={() => setConfirming(null)}>
                      Cancel
                    </Button>
                  </span>
                ) : (
                  <span className="flex items-center gap-2">
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={rowBusy !== null}
                      onClick={() =>
                        act(
                          account,
                          () => request(`${base}/${account.id}`, { method: "PATCH", body: { paused: !account.paused } }),
                          account.paused ? `${account.name} is active again.` : `${account.name} is paused. Its posts stay.`,
                        )
                      }
                    >
                      {account.paused ? "Resume" : "Pause"}
                    </Button>
                    <Button variant="ghost" size="sm" disabled={rowBusy !== null} onClick={() => setConfirming(account.id)}>
                      Delete
                    </Button>
                  </span>
                )}
              </li>
            ))}
          </ul>

          {list.meta.last_page > 1 ? (
            <div className="flex items-center justify-between gap-4 pt-4 text-[0.875rem] text-ink-2">
              <span>
                Page {list.meta.page} of {list.meta.last_page}
              </span>
              <span className="flex gap-2">
                <Button variant="outline" size="sm" disabled={list.meta.page <= 1} onClick={() => load(list.meta.page - 1)}>
                  Previous
                </Button>
                <Button variant="outline" size="sm" disabled={list.meta.page >= list.meta.last_page} onClick={() => load(list.meta.page + 1)}>
                  Next
                </Button>
              </span>
            </div>
          ) : null}
        </div>
      )}
    </Panel>
  );
}
