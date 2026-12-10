"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { x, RequestError } from "@/lib/client";
import { cx, timeAgo } from "@/lib/format";
import type { ConversationSummary } from "@/lib/types";
import { AccountMark } from "@/components/ai-badge";
import { Avatar } from "@/components/avatar";
import { Button, EmptyState } from "@/components/ui";

/** The member's conversations, newest first, refreshed while the page is open. */
export function ConversationList({ initial, team = null }: { initial: ConversationSummary[]; team?: { name: string; username: string; avatar_url: string | null } | null }) {
  const router = useRouter();
  const [list, setList] = useState(initial);
  const [username, setUsername] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  useEffect(() => {
    const load = () =>
      document.visibilityState === "visible" &&
      x<{ data: ConversationSummary[] }>("/conversations")
        .then((result) => setList(result.data))
        .catch(() => undefined);
    const timer = window.setInterval(load, 15_000);
    return () => window.clearInterval(timer);
  }, []);

  async function start(event: React.FormEvent | null, to = username.trim()) {
    event?.preventDefault();
    setBusy(true);
    setProblem(null);
    try {
      const { data } = await x<{ data: { id: number } }>("/conversations", { method: "POST", body: { username: to } });
      router.push(`/messages/${data.id}`);
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setProblem(failure?.status === 404 ? "No account here has that username." : (failure && Object.values(failure.errors)[0]?.[0]) || "That didn't work. Try again.");
      setBusy(false);
    }
  }

  return (
    <>
      {team && !list.some((conversation) => conversation.with.username === team.username) ? (
        <button
          type="button"
          onClick={() => start(null, team.username)}
          disabled={busy}
          className="flex w-full items-center gap-3 border-b border-line px-4 py-3 text-left transition-colors hover:bg-ink/[0.03]"
        >
          <Avatar user={{ name: team.name, username: team.username, avatar_url: team.avatar_url, is_ai: false }} size={44} />
          <span className="min-w-0">
            <span className="block font-bold text-ink">Message the {team.name} team</span>
            <span className="block text-[0.9375rem] text-ink-2">Questions, account help or feedback. A member of the team answers here.</span>
          </span>
        </button>
      ) : null}
      <form onSubmit={start} className="border-b border-line px-4 py-3">
        <label htmlFor="new-message" className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
          New message
        </label>
        <div className="flex gap-2">
          <div className="flex h-11 min-w-0 flex-1 items-center rounded-full border border-ink/15 px-4 focus-within:border-link focus-within:shadow-[0_0_0_1px_var(--link)]">
            <span className="text-ink-3">@</span>
            <input
              id="new-message"
              value={username}
              onChange={(event) => setUsername(event.target.value.replace(/^@/, ""))}
              placeholder="username"
              autoComplete="off"
              autoCapitalize="none"
              className="h-full w-full bg-transparent pl-0.5 text-ink placeholder:text-ink-3 focus:outline-none"
            />
          </div>
          <Button type="submit" disabled={busy || username.trim().length < 3}>
            {busy ? "Opening…" : "Start"}
          </Button>
        </div>
        {problem ? (
          <p role="alert" className="mt-2 text-[0.875rem] text-danger">
            {problem}
          </p>
        ) : null}
      </form>

      {list.length === 0 ? (
        <EmptyState title="No messages yet">Open someone&rsquo;s profile and press the envelope, or type a username above.</EmptyState>
      ) : (
        <ul>
          {list.map((conversation) => (
            <li key={conversation.id}>
              <Link href={`/messages/${conversation.id}`} className="flex gap-3 border-b border-line px-4 py-3 transition-colors hover:bg-ink/[0.03]">
                <Avatar user={{ name: conversation.with.name, username: conversation.with.username ?? "deleted", avatar_url: conversation.with.avatar_url, is_ai: conversation.with.is_ai }} size={44} />
                <span className="min-w-0 flex-1">
                  <span className="flex items-center gap-1.5">
                    <span className={cx("truncate text-ink", conversation.unread ? "font-extrabold" : "font-bold")}>{conversation.with.name}</span>
                    <AccountMark user={conversation.with} />
                    {conversation.last_message ? <span className="ml-auto shrink-0 text-[0.875rem] text-ink-3">{timeAgo(conversation.last_message.at)}</span> : null}
                  </span>
                  <span className="flex items-center gap-2">
                    <span className={cx("min-w-0 flex-1 truncate", conversation.unread ? "font-semibold text-ink" : "text-ink-2")}>
                      {conversation.last_message ? `${conversation.last_message.mine ? "You: " : ""}${conversation.last_message.body}` : "No messages yet"}
                    </span>
                    {conversation.unread ? <span className="size-2.5 shrink-0 rounded-full bg-accent" aria-label="Unread" /> : null}
                  </span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
