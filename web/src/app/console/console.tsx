"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { ArrowLeft, Sparkles, StickyNote } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { count, cx, timeAgo } from "@/lib/format";
import type { ConsoleMessage, ConsoleNote, ConsoleRow, ConsoleSummary, ConsoleThread, PageMeta, Peer } from "@/lib/types";
import { AiBadge } from "@/components/ai-badge";
import { Avatar } from "@/components/avatar";
import { Notice, Pill } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Filter = "waiting" | "mine" | "unassigned" | "all";

const FILTERS: { id: Filter; label: string; count: (summary: ConsoleSummary) => number }[] = [
  { id: "waiting", label: "Waiting", count: (summary) => summary.waiting },
  { id: "mine", label: "Mine", count: (summary) => summary.mine },
  { id: "unassigned", label: "Unassigned", count: (summary) => summary.unassigned },
  { id: "all", label: "All", count: (summary) => summary.all },
];

const face = (peer: Peer | null) => ({ name: peer?.name ?? "Deleted account", username: peer?.username ?? "deleted", avatar_url: peer?.avatar_url ?? null, is_ai: peer?.is_ai ?? false });
const failureText = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};
const clock = (iso: string) => new Date(iso).toLocaleString([], { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" });

/** How long a member has been waiting, in words an operator can act on. */
function Waiting({ since, now }: { since: string | null; now: number }) {
  if (!since) {
    return <Pill>Answered</Pill>;
  }
  const minutes = (now - new Date(since).getTime()) / 60_000;
  return <Pill tone={minutes >= 60 ? "bad" : "ai"}>Waiting {timeAgo(since, now)}</Pill>;
}

/** The current time, moved on every half minute so waiting times stay true. */
function useNow(): number {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 30_000);
    return () => window.clearInterval(timer);
  }, []);
  return now;
}

/**
 * The console: a queue on one side, the open conversation on the other. The
 * queue and the open conversation refresh every few seconds, so several
 * operators can work side by side.
 */
export function Console({ me, initialSummary, initialList }: { me: { id: number; name: string }; initialSummary: ConsoleSummary; initialList: ConsoleRow[] }) {
  const [summary, setSummary] = useState(initialSummary);
  const [filter, setFilter] = useState<Filter>("waiting");
  const [list, setList] = useState(initialList);
  const [openId, setOpenId] = useState<number | null>(null);
  const now = useNow();

  const refresh = useCallback(async (which: Filter) => {
    const [nextSummary, nextList] = await Promise.all([
      x<{ data: ConsoleSummary }>("/console/summary"),
      x<{ data: ConsoleRow[]; meta: PageMeta }>(`/console/conversations?filter=${which}`),
    ]);
    setSummary(nextSummary.data);
    setList(nextList.data);
    window.dispatchEvent(new Event("messages:changed"));
  }, []);

  useEffect(() => {
    const timer = window.setInterval(() => document.visibilityState === "visible" && refresh(filter).catch(() => undefined), 10_000);
    return () => window.clearInterval(timer);
  }, [filter, refresh]);

  function choose(next: Filter) {
    setFilter(next);
    refresh(next).catch(() => undefined);
  }

  return (
    <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
      <section aria-label="Conversations" className={cx("rounded-2xl border border-line bg-bg", openId !== null && "max-lg:hidden")}>
        <div role="tablist" aria-label="Which conversations" className="flex gap-1 border-b border-line p-2">
          {FILTERS.map((option) => (
            <button
              key={option.id}
              type="button"
              role="tab"
              aria-selected={filter === option.id}
              onClick={() => choose(option.id)}
              className={cx("flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg px-2 text-[0.875rem] transition-colors", filter === option.id ? "bg-ink/[0.08] font-bold text-ink" : "font-medium text-ink-2 hover:bg-ink/[0.05]")}
            >
              {option.label}
              <span className="tabular-nums text-ink-3">{count(option.count(summary))}</span>
            </button>
          ))}
        </div>

        {list.length === 0 ? (
          <p className="px-5 py-10 text-center text-ink-2">
            {filter === "waiting" ? "Nobody is waiting for an answer." : filter === "mine" ? "No conversation is assigned to you." : filter === "unassigned" ? "Every waiting conversation has an operator." : "No member has messaged a managed profile yet."}
          </p>
        ) : (
          <ul>
            {list.map((row) => (
              <li key={row.id} className="border-b border-line last:border-b-0">
                <button type="button" onClick={() => setOpenId(row.id)} aria-current={openId === row.id ? "true" : undefined} className={cx("flex w-full gap-3 px-4 py-3 text-left transition-colors hover:bg-ink/[0.03]", openId === row.id && "bg-ink/[0.05]")}>
                  <Avatar user={face(row.member)} size={40} />
                  <span className="min-w-0 flex-1">
                    <span className="flex items-baseline gap-2">
                      <span className="truncate font-bold text-ink">{row.member?.name ?? "Deleted account"}</span>
                      {row.last_message ? <span className="ml-auto shrink-0 text-[0.8125rem] text-ink-3">{timeAgo(row.last_message.at)}</span> : null}
                    </span>
                    <span className="block truncate text-[0.875rem] text-ink-3">to {row.persona?.name ?? "a deleted profile"}</span>
                    <span className="mt-0.5 block truncate text-[0.9375rem] text-ink-2">
                      {row.last_message ? `${row.last_message.from_member ? "" : "Reply: "}${row.last_message.body}` : ""}
                    </span>
                    <span className="mt-1.5 flex flex-wrap items-center gap-2">
                      <Waiting since={row.waiting_since} now={now} />
                      <span className="text-[0.8125rem] text-ink-3">{row.assignee ? (row.assignee.id === me.id ? "Assigned to you" : `Assigned to ${row.assignee.name}`) : "Unassigned"}</span>
                    </span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>

      {openId === null ? (
        <section className="hidden rounded-2xl border border-dashed border-ink/20 px-6 py-16 text-center text-ink-2 lg:block">
          <p className="font-semibold text-ink">Choose a conversation</p>
          <p className="mt-1">
            {summary.waiting > 0 ? `${count(summary.waiting)} ${summary.waiting === 1 ? "member is" : "members are"} waiting. The longest wait is at the top.` : "New messages to managed profiles appear on the left."}
          </p>
        </section>
      ) : (
        <OpenConversation key={openId} id={openId} me={me} operators={summary.operators} onBack={() => setOpenId(null)} onChanged={() => refresh(filter).catch(() => undefined)} />
      )}
    </div>
  );
}

function OpenConversation({ id, me, operators, onBack, onChanged }: { id: number; me: { id: number; name: string }; operators: Peer[]; onBack: () => void; onChanged: () => void }) {
  const [row, setRow] = useState<ConsoleRow | null>(null);
  const [messages, setMessages] = useState<ConsoleMessage[]>([]);
  const [notes, setNotes] = useState<ConsoleNote[]>([]);
  const [text, setText] = useState("");
  const [suggested, setSuggested] = useState<string | null>(null);
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [missing, setMissing] = useState(false);
  const lastId = useRef(0);
  const bottom = useRef<HTMLDivElement>(null);
  const now = useNow();

  const add = (incoming: ConsoleMessage[]) =>
    setMessages((current) => {
      const known = new Set(current.map((message) => message.id));
      const fresh = incoming.filter((message) => !known.has(message.id));
      if (fresh.length === 0) return current;
      lastId.current = Math.max(lastId.current, ...fresh.map((message) => message.id));
      return [...current, ...fresh].sort((a, b) => a.id - b.id);
    });

  useEffect(() => {
    let alive = true;
    const load = (after: number) =>
      x<ConsoleThread>(`/console/conversations/${id}${after ? `?after=${after}` : ""}`)
        .then((thread) => {
          if (!alive) return;
          setRow(thread.data);
          setNotes(thread.notes);
          add(thread.messages);
        })
        .catch((caught) => alive && caught instanceof RequestError && caught.status === 404 && setMissing(true));

    load(0);
    const timer = window.setInterval(() => document.visibilityState === "visible" && load(lastId.current), 5000);
    return () => {
      alive = false;
      window.clearInterval(timer);
    };
  }, [id]);

  useEffect(() => {
    bottom.current?.scrollIntoView({ block: "nearest" });
  }, [messages.length]);

  async function run(name: string, work: () => Promise<void>, fallback: string) {
    setBusy(name);
    setProblem(null);
    try {
      await work();
      onChanged();
    } catch (caught) {
      setProblem(failureText(caught, fallback));
    } finally {
      setBusy(null);
    }
  }

  const reply = () =>
    run(
      "reply",
      async () => {
        const result = await x<{ data: ConsoleMessage; conversation: ConsoleRow }>(`/console/conversations/${id}/reply`, {
          method: "POST",
          // Counted as "from a suggestion" only while the draft is still mostly the suggestion.
          body: { body: text.trim(), from_suggestion: suggested !== null && text.trim().slice(0, 20) === suggested.slice(0, 20) },
        });
        add([result.data]);
        setRow(result.conversation);
        setText("");
        setSuggested(null);
      },
      "The reply was not sent. Try again.",
    );

  const suggest = () =>
    run(
      "suggest",
      async () => {
        const { data } = await x<{ data: { text: string } }>(`/console/conversations/${id}/suggest`, { method: "POST" });
        setText(data.text);
        setSuggested(data.text);
      },
      "No suggestion could be written. Write the reply yourself.",
    );

  const assign = (operatorId: number | null) =>
    run("assign", async () => setRow((await x<{ data: ConsoleRow }>(`/console/conversations/${id}/assignee`, { method: "PUT", body: { operator_id: operatorId } })).data), "The conversation was not reassigned.");

  const settle = () => run("settle", async () => setRow((await x<{ data: ConsoleRow }>(`/console/conversations/${id}/settle`, { method: "POST" })).data), "That didn't work. Try again.");

  const addNote = () =>
    run(
      "note",
      async () => {
        const { data } = await x<{ data: ConsoleNote }>(`/console/conversations/${id}/notes`, { method: "POST", body: { body: note.trim() } });
        setNotes((current) => [...current, data]);
        setNote("");
      },
      "The note was not saved.",
    );

  if (missing) {
    return (
      <section className="rounded-2xl border border-line bg-bg px-6 py-12 text-center">
        <p className="font-semibold text-ink">This conversation is no longer available.</p>
        <Button variant="outline" className="mt-4" onClick={onBack}>
          Back to the list
        </Button>
      </section>
    );
  }

  if (!row) {
    return <div className="skeleton h-[480px] rounded-2xl" />;
  }

  const personaName = row.persona?.name ?? "the profile";

  return (
    <section aria-label={`Conversation with ${row.member?.name ?? "a member"}`} className="rounded-2xl border border-line bg-bg">
      <header className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-line px-4 py-3">
        <button type="button" onClick={onBack} aria-label="Back to the list" className="flex size-9 items-center justify-center rounded-full hover:bg-ink/[0.07] lg:hidden">
          <ArrowLeft size={20} />
        </button>
        <Avatar user={face(row.member)} size={40} />
        <div className="min-w-0 flex-1 basis-[180px]">
          <p className="truncate font-bold text-ink">{row.member?.name ?? "Deleted account"}</p>
          <p className="flex items-center gap-1.5 text-[0.875rem] text-ink-3">
            <span className="truncate">
              {row.member?.username ? `@${row.member.username}` : ""} writing to {personaName}
            </span>
            <span className="shrink-0">
              <AiBadge />
            </span>
          </p>
        </div>
        <Waiting since={row.waiting_since} now={now} />
        <label className="flex items-center gap-2 text-[0.875rem] text-ink-2">
          <span>Assigned to</span>
          <select
            value={row.assignee?.id ?? ""}
            disabled={busy !== null}
            onChange={(event) => assign(event.target.value ? Number(event.target.value) : null)}
            className="h-9 rounded-lg border border-ink/15 bg-bg px-2 text-ink focus:border-link focus:outline-none"
          >
            <option value="">Nobody</option>
            {operators.map((operator) => (
              <option key={operator.id} value={operator.id ?? ""}>
                {operator.id === me.id ? `${operator.name} (you)` : operator.name}
              </option>
            ))}
          </select>
        </label>
      </header>

      <div className="grid xl:grid-cols-[minmax(0,1fr)_300px]">
        <div className="min-w-0 xl:border-r xl:border-line">
          <ol className="max-h-[52dvh] min-h-[220px] space-y-2.5 overflow-y-auto px-4 py-4" aria-live="polite">
            {messages.map((message) => (
              <li key={message.id} className={cx("flex flex-col", message.from_member ? "items-start" : "items-end")}>
                <p className={cx("max-w-[82%] whitespace-pre-wrap break-words px-4 py-2.5 leading-snug", message.from_member ? "rounded-[20px] rounded-bl-md bg-surface text-ink" : "rounded-[20px] rounded-br-md bg-ai-soft text-ink")}>
                  {message.body}
                </p>
                <p className="mt-1 px-1 text-[0.75rem] text-ink-3">
                  {message.from_member ? row.member?.name : `${message.operator?.name ?? "A former operator"} as ${personaName}${message.from_suggestion ? ", from a suggested draft" : ""}`}
                  , {clock(message.at)}
                </p>
              </li>
            ))}
            <div ref={bottom} />
          </ol>

          <div className="border-t border-line p-4">
            {problem ? (
              <div className="mb-3">
                <Notice tone="bad">{problem}</Notice>
              </div>
            ) : null}
            <label htmlFor="console-reply" className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
              Reply as {personaName}
            </label>
            <textarea
              id="console-reply"
              rows={3}
              maxLength={1000}
              value={text}
              onChange={(event) => setText(event.target.value)}
              placeholder="Write the answer the member will read"
              className="w-full rounded-xl border border-ink/15 bg-bg px-3.5 py-2.5 text-ink placeholder:text-ink-3 focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none"
            />
            {suggested !== null ? <p className="mt-1 text-[0.8125rem] text-ink-3">This is a suggested draft. Read it, and change anything that is not right, before you send it.</p> : null}
            <div className="mt-3 flex flex-wrap items-center gap-2.5">
              <Button onClick={reply} disabled={busy !== null || text.trim() === ""}>
                {busy === "reply" ? "Sending…" : "Send reply"}
              </Button>
              <Button variant="outline" onClick={suggest} disabled={busy !== null}>
                <Sparkles size={16} aria-hidden="true" />
                {busy === "suggest" ? "Writing…" : "Suggest a reply"}
              </Button>
              {row.waiting_since ? (
                <Button variant="ghost" onClick={settle} disabled={busy !== null}>
                  No reply needed
                </Button>
              ) : null}
            </div>
            <p className="mt-3 text-[0.8125rem] leading-relaxed text-ink-3">The member sees your reply coming from {personaName}, and is told on that page that the team answers these messages. Your name is not shown to them.</p>
          </div>
        </div>

        <aside aria-label="Internal notes" className="border-t border-line p-4 xl:border-t-0">
          <h3 className="flex items-center gap-2 text-[0.9375rem] font-bold text-ink">
            <StickyNote size={16} aria-hidden="true" />
            Notes for the team
          </h3>
          <p className="mt-0.5 text-[0.8125rem] text-ink-3">Only operators see these. The member never does.</p>
          {notes.length > 0 ? (
            <ul className="mt-3 space-y-2.5">
              {notes.map((item) => (
                <li key={item.id} className="rounded-xl bg-surface px-3 py-2.5 text-[0.9375rem] text-ink">
                  <p className="whitespace-pre-wrap break-words">{item.body}</p>
                  <p className="mt-1 text-[0.75rem] text-ink-3">
                    {item.author}, {clock(item.at)}
                  </p>
                </li>
              ))}
            </ul>
          ) : null}
          <label htmlFor="console-note" className="sr-only">
            Add a note
          </label>
          <textarea
            id="console-note"
            rows={2}
            maxLength={2000}
            value={note}
            onChange={(event) => setNote(event.target.value)}
            placeholder="Add a note"
            className="mt-3 w-full rounded-xl border border-ink/15 bg-bg px-3 py-2 text-[0.9375rem] text-ink placeholder:text-ink-3 focus:border-link focus:outline-none"
          />
          <Button variant="outline" size="sm" className="mt-2" onClick={addNote} disabled={busy !== null || note.trim() === ""}>
            Save note
          </Button>
        </aside>
      </div>
    </section>
  );
}
