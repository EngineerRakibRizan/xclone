"use client";

import Link from "next/link";
import { useState } from "react";
import { x, RequestError } from "@/lib/client";
import { cx, plural, timeAgo } from "@/lib/format";
import type { ReportedPost } from "@/lib/types";
import { Notice, Pill } from "@/components/admin/kit";
import { Button } from "@/components/ui";

const REASONS: Record<string, string> = { spam: "Spam or advertising", scam: "A scam or fraud", abuse: "Abuse or harassment", wrong: "False or misleading", other: "Something else" };

const OUTCOME: Record<string, { label: string; tone: "good" | "bad" | "neutral" }> = {
  removed: { label: "Post removed", tone: "bad" },
  dismissed: { label: "Left up", tone: "neutral" },
  escalated: { label: "Passed to the platform owner", tone: "neutral" },
};

export function Reports({ initial, settled }: { initial: ReportedPost[]; settled: boolean }) {
  const [entries, setEntries] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  async function settle(entry: ReportedPost, action: "dismiss" | "remove" | "remove_suspend") {
    if (!entry.post) return;
    setBusy(`${action}-${entry.post.id}`);
    setMessage(null);
    try {
      const { data } = await x<{ data: { status: string; suspended: boolean } }>(`/manage/reports/${entry.post.id}`, { method: "POST", body: { action } });
      setEntries((current) => current.filter((row) => row.post?.id !== entry.post?.id));
      setMessage({
        tone: "good",
        text:
          data.status === "dismissed"
            ? "Left up. The reports are closed."
            : data.status === "escalated"
              ? "This post is from a shared profile that every network sees, so it was passed to the platform owner to remove."
              : data.suspended
                ? "Post removed and its author suspended."
                : action === "remove_suspend"
                  ? "Post removed. Its author is not a member account, so nobody was suspended."
                  : "Post removed.",
      });
    } catch (caught) {
      setMessage({ tone: "bad", text: caught instanceof RequestError ? caught.message : "That did not work. Try again." });
    } finally {
      setBusy(null);
    }
  }

  const tab = "rounded-full px-3 py-1.5 text-[0.875rem] font-semibold transition-colors";

  return (
    <div className="space-y-4">
      <div className="flex gap-2">
        <Link href="/admin/reports" aria-current={!settled ? "page" : undefined} className={cx(tab, !settled ? "bg-ink text-bg" : "bg-ink/[0.06] text-ink-2 hover:bg-ink/[0.1]")}>
          Open
        </Link>
        <Link href="/admin/reports?status=settled" aria-current={settled ? "page" : undefined} className={cx(tab, settled ? "bg-ink text-bg" : "bg-ink/[0.06] text-ink-2 hover:bg-ink/[0.1]")}>
          Settled
        </Link>
      </div>

      {message ? <Notice tone={message.tone}>{message.text}</Notice> : null}

      {entries.length === 0 ? (
        <p className="rounded-2xl border border-line bg-bg px-5 py-10 text-ink-2">{settled ? "No reports have been settled yet." : "No open reports. When a member reports a post, it appears here."}</p>
      ) : (
        <ul className="space-y-4">
          {entries.map((entry) => (
            <li key={entry.post?.id ?? entry.latest_at} className="rounded-2xl border border-line bg-bg p-5">
              <div className="flex flex-wrap items-center gap-2 text-[0.9375rem]">
                <span className="font-bold text-ink">{entry.post?.author?.name ?? "Deleted account"}</span>
                {entry.post?.author ? <span className="text-ink-3">@{entry.post.author.username}</span> : null}
                {entry.post ? <span className="text-ink-3">· {timeAgo(entry.post.created_at)}</span> : null}
                <Pill tone="bad">{plural(entry.count, "report")}</Pill>
                {entry.post?.shared ? <Pill>Shared profile</Pill> : null}
                {entry.post?.author?.suspended ? <Pill tone="bad">Author suspended</Pill> : null}
                {settled && OUTCOME[entry.status] ? <Pill tone={OUTCOME[entry.status].tone}>{OUTCOME[entry.status].label}</Pill> : null}
              </div>

              <p className="mt-2 whitespace-pre-wrap break-words rounded-xl bg-surface px-4 py-3 text-ink">{entry.post?.body ?? "This post no longer exists."}</p>

              <ul className="mt-3 space-y-1.5 text-[0.9375rem]">
                {entry.reports.map((report) => (
                  <li key={report.id} className="text-ink-2">
                    <span className="font-semibold text-ink">{REASONS[report.reason] ?? report.reason}</span>
                    {report.reporter ? <span> · reported by @{report.reporter.username}</span> : null}
                    <span className="text-ink-3"> · {timeAgo(report.created_at)}</span>
                    {report.note ? <span className="block text-ink">“{report.note}”</span> : null}
                  </li>
                ))}
              </ul>

              {!settled && entry.post ? (
                <div className="mt-4 flex flex-wrap gap-2">
                  <Button variant="outline" size="sm" disabled={busy !== null} onClick={() => settle(entry, "dismiss")}>
                    {busy === `dismiss-${entry.post.id}` ? "Closing…" : "Nothing wrong, leave it up"}
                  </Button>
                  <Button variant="danger" size="sm" disabled={busy !== null} onClick={() => settle(entry, "remove")}>
                    {busy === `remove-${entry.post.id}` ? "Removing…" : entry.post.shared ? "Ask the platform owner to remove it" : "Remove the post"}
                  </Button>
                  {!entry.post.shared && entry.post.author?.is_member && !entry.post.author.suspended ? (
                    <Button variant="danger" size="sm" disabled={busy !== null} onClick={() => settle(entry, "remove_suspend")}>
                      {busy === `remove_suspend-${entry.post.id}` ? "Working…" : "Remove and suspend the author"}
                    </Button>
                  ) : null}
                  <Link href={`/post/${entry.post.id}`} className="inline-flex h-8 items-center px-2 text-[0.875rem] font-semibold text-link hover:underline">
                    Open the post
                  </Link>
                </div>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
