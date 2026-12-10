"use client";

import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { plural } from "@/lib/format";
import { Notice, Pill } from "@/components/admin/kit";
import { Button } from "@/components/ui";

export type Escalated = {
  post: { id: number; body: string; removed: boolean; author: { name: string; username: string } | null; created_at: string } | null;
  count: number;
  networks: string[];
  reasons: string[];
  notes: string[];
};

const REASONS: Record<string, string> = { spam: "Spam", scam: "Scam or fraud", abuse: "Abuse", wrong: "False or misleading", other: "Other" };

export function EscalatedReports({ initial }: { initial: Escalated[] }) {
  const [entries, setEntries] = useState(initial);
  const [busy, setBusy] = useState<number | null>(null);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  async function settle(postId: number, action: "remove" | "dismiss") {
    setBusy(postId);
    setMessage(null);
    try {
      await request(`/api/padmin/reports/${postId}`, { method: "POST", body: { action } });
      setEntries((current) => current.filter((entry) => entry.post?.id !== postId));
      setMessage({ tone: "good", text: action === "remove" ? "Post removed from every network." : "Left up. The reports are closed." });
    } catch (caught) {
      setMessage({ tone: "bad", text: caught instanceof RequestError ? caught.message : "That did not work. Try again." });
    } finally {
      setBusy(null);
    }
  }

  return (
    <div className="space-y-4">
      {message ? <Notice tone={message.tone}>{message.text}</Notice> : null}
      {entries.length === 0 ? (
        <p className="rounded-2xl border border-line bg-bg px-5 py-10 text-ink-2">Nothing waiting. Businesses settle reports about their own members&apos; posts themselves.</p>
      ) : (
        <ul className="space-y-4">
          {entries.map((entry) => (
            <li key={entry.post?.id ?? entry.notes.join()} className="rounded-2xl border border-line bg-bg p-5">
              <p className="flex flex-wrap items-center gap-2 text-[0.9375rem]">
                <span className="font-bold text-ink">{entry.post?.author?.name ?? "Deleted profile"}</span>
                {entry.post?.author ? <span className="text-ink-3">@{entry.post.author.username}</span> : null}
                <Pill tone="bad">{plural(entry.count, "report")}</Pill>
                {entry.reasons.map((reason) => (
                  <Pill key={reason}>{REASONS[reason] ?? reason}</Pill>
                ))}
              </p>
              <p className="mt-2 whitespace-pre-wrap break-words rounded-xl bg-surface px-4 py-3 text-ink">{entry.post?.body ?? "This post no longer exists."}</p>
              <p className="mt-2 text-[0.9375rem] text-ink-2">Passed up by {entry.networks.join(", ") || "a network"}.</p>
              {entry.notes.map((note) => (
                <p key={note} className="mt-1 text-[0.9375rem] text-ink">“{note}”</p>
              ))}
              {entry.post ? (
                <div className="mt-4 flex gap-2">
                  <Button variant="outline" size="sm" disabled={busy !== null} onClick={() => settle(entry.post!.id, "dismiss")}>
                    Leave it up
                  </Button>
                  <Button variant="danger" size="sm" disabled={busy !== null} onClick={() => settle(entry.post!.id, "remove")}>
                    {busy === entry.post.id ? "Removing…" : "Remove from every network"}
                  </Button>
                </div>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
