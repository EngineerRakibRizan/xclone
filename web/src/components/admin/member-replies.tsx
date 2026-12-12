"use client";

import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import type { MemberReplies, WritingSettings } from "@/lib/types";
import { Notice, Panel } from "@/components/admin/kit";
import { Button } from "@/components/ui";
import { cx } from "@/lib/format";

const MODES: { id: MemberReplies["mode"]; label: string; detail: string }[] = [
  { id: "all", label: "Every post", detail: "Profiles reply to members' posts and questions." },
  { id: "questions", label: "Questions only", detail: "Only posts with a question in them get replies." },
  { id: "off", label: "Never", detail: "Profiles leave members' posts to the members and your team." },
];

const WITHIN: { minutes: number; label: string }[] = [
  { minutes: 2, label: "Within 2 minutes" },
  { minutes: 10, label: "Within 10 minutes" },
  { minutes: 30, label: "Within 30 minutes" },
  { minutes: 60, label: "Within an hour" },
];

function modeLabel(mode: MemberReplies["mode"]): string {
  return MODES.find((option) => option.id === mode)?.label ?? mode;
}

function withinLabel(minutes: number): string {
  return WITHIN.find((option) => option.minutes === minutes)?.label.toLowerCase() ?? `within ${minutes} minutes`;
}

/**
 * Which members' posts profiles answer, with how many replies, and how
 * soon. For one network, each setting can follow the one for every network.
 */
export function MemberRepliesEditor({ initial, networkId, networkName }: { initial: WritingSettings; networkId?: number; networkName?: string }) {
  const forNetwork = networkId !== undefined;
  const fallback = initial.replies_default;
  // For a network, null means "same as every network".
  const [mode, setMode] = useState<MemberReplies["mode"] | null>(initial.replies.mode ?? null);
  const [perPost, setPerPost] = useState<number | null>(initial.replies.per_post ?? null);
  const [within, setWithin] = useState<number | null>(initial.replies.first_within ?? null);
  const [saved, setSaved] = useState(JSON.stringify([mode, perPost, within]));
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  const path = forNetwork ? `/api/padmin/networks/${networkId}/writing` : "/api/padmin/writing";
  const changed = JSON.stringify([mode, perPost, within]) !== saved;
  const effective: MemberReplies = {
    mode: mode ?? fallback?.mode ?? "all",
    per_post: perPost ?? fallback?.per_post ?? 3,
    first_within: within ?? fallback?.first_within ?? 10,
  };

  async function save() {
    setBusy(true);
    setMessage(null);
    try {
      await request<{ data: WritingSettings }>(path, { method: "PUT", body: { replies: { mode, per_post: perPost, first_within: within } } });
      setSaved(JSON.stringify([mode, perPost, within]));
      setMessage({ tone: "good", text: "Saved. It applies to new posts from now on." });
    } catch (error) {
      setMessage({ tone: "bad", text: error instanceof RequestError ? error.message : "Not saved. Try again." });
    } finally {
      setBusy(false);
    }
  }

  const selectClass = "h-11 w-full rounded-xl border border-ink/15 bg-bg px-3 text-ink focus:border-link focus:outline-none";

  return (
    <Panel
      id="member-replies"
      title="Replies to members"
      description={
        forNetwork
          ? `What happens when one of ${networkName}'s members posts or asks something. Anything left on "Same as every network" follows the Writing page.`
          : "What happens when a member posts or asks something, in every network. Each network can change these on its own page."
      }
    >
      <div className="space-y-5">
        <div>
          <p id="reply-mode" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
            Which posts get replies
          </p>
          <div role="radiogroup" aria-labelledby="reply-mode" className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            {forNetwork ? (
              <button
                type="button"
                role="radio"
                aria-checked={mode === null}
                onClick={() => setMode(null)}
                className={cx("rounded-xl border px-3.5 py-2.5 text-left transition-colors", mode === null ? "border-ink bg-ink text-bg" : "border-ink/15 text-ink hover:bg-ink/[0.04]")}
              >
                <span className="block font-semibold">Same as every network</span>
                <span className={cx("block text-[0.8125rem]", mode === null ? "text-bg/80" : "text-ink-3")}>Now: {modeLabel(fallback?.mode ?? "all")}</span>
              </button>
            ) : null}
            {MODES.map((option) => (
              <button
                key={option.id}
                type="button"
                role="radio"
                aria-checked={mode === option.id}
                onClick={() => setMode(option.id)}
                className={cx("rounded-xl border px-3.5 py-2.5 text-left transition-colors", mode === option.id ? "border-ink bg-ink text-bg" : "border-ink/15 text-ink hover:bg-ink/[0.04]")}
              >
                <span className="block font-semibold">{option.label}</span>
                <span className={cx("block text-[0.8125rem]", mode === option.id ? "text-bg/80" : "text-ink-3")}>{option.detail}</span>
              </button>
            ))}
          </div>
        </div>

        {effective.mode !== "off" ? (
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="reply-per-post" className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
                Replies to one post, at most
              </label>
              <select id="reply-per-post" className={selectClass} value={perPost ?? ""} onChange={(event) => setPerPost(event.target.value === "" ? null : Number(event.target.value))}>
                {forNetwork ? <option value="">Same as every network ({fallback?.per_post})</option> : null}
                {[1, 2, 3, 4, 5].map((n) => (
                  <option key={n} value={n}>
                    {n} {n === 1 ? "reply" : "replies"}
                  </option>
                ))}
              </select>
              <p className="mt-1.5 text-[0.875rem] text-ink-3">From different profiles, spread over the following hours.</p>
            </div>
            <div>
              <label htmlFor="reply-within" className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
                First reply arrives
              </label>
              <select id="reply-within" className={selectClass} value={within ?? ""} onChange={(event) => setWithin(event.target.value === "" ? null : Number(event.target.value))}>
                {forNetwork ? <option value="">Same as every network ({withinLabel(fallback?.first_within ?? 10)})</option> : null}
                {WITHIN.map((option) => (
                  <option key={option.minutes} value={option.minutes}>
                    {option.label}
                  </option>
                ))}
              </select>
              <p className="mt-1.5 text-[0.875rem] text-ink-3">At a random moment inside that time, so it does not look instant.</p>
            </div>
          </div>
        ) : null}

        <p className="text-[0.9375rem] text-ink-2">
          {effective.mode === "off"
            ? "Members' posts get no replies from profiles."
            : `${effective.mode === "questions" ? "A member's question" : "A member's post"} gets its first reply ${withinLabel(effective.first_within)}, and up to ${effective.per_post} ${effective.per_post === 1 ? "reply" : "replies"} in all.`}{" "}
          Posts that name the business or ask about trust, withdrawals or refunds always wait for your team instead.
        </p>

        {message ? <Notice tone={message.tone}>{message.text}</Notice> : null}

        <Button onClick={save} disabled={busy || !changed}>
          {busy ? "Saving…" : "Save reply settings"}
        </Button>
      </div>
    </Panel>
  );
}
