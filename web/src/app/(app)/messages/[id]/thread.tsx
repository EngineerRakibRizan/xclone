"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { ArrowLeft, SendHorizontal, UserRoundCheck } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { cx, fullDate } from "@/lib/format";
import type { ConversationPage, DirectMessage } from "@/lib/types";
import { AiBadge } from "@/components/ai-badge";
import { Avatar } from "@/components/avatar";
import { BrandName } from "@/components/brand";

const MAX = 1000;
const clock = (iso: string) => new Date(iso).toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });

/**
 * One conversation. New messages are fetched every few seconds while the
 * page is in view. With an AI account, the page says plainly that the
 * community's team reads and answers, and each such answer is marked.
 */
export function Thread({ initial }: { initial: ConversationPage }) {
  const conversation = initial.data;
  const peer = conversation.with;
  const [messages, setMessages] = useState(initial.messages);
  const [hasMore, setHasMore] = useState(initial.has_more);
  const [text, setText] = useState("");
  const [sending, setSending] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const bottom = useRef<HTMLDivElement>(null);
  const lastId = useRef(initial.messages.at(-1)?.id ?? 0);

  const add = (incoming: DirectMessage[]) =>
    setMessages((current) => {
      const known = new Set(current.map((message) => message.id));
      const fresh = incoming.filter((message) => !known.has(message.id));
      if (fresh.length === 0) return current;
      lastId.current = Math.max(lastId.current, ...fresh.map((message) => message.id));
      return [...current, ...fresh].sort((a, b) => a.id - b.id);
    });

  useEffect(() => {
    bottom.current?.scrollIntoView({ block: "end" });
    window.dispatchEvent(new Event("messages:changed"));
  }, [messages.length]);

  useEffect(() => {
    const timer = window.setInterval(() => {
      if (document.visibilityState !== "visible") return;
      x<ConversationPage>(`/conversations/${conversation.id}?after=${lastId.current}`)
        .then((page) => add(page.messages))
        .catch(() => undefined);
    }, 4000);
    return () => window.clearInterval(timer);
  }, [conversation.id]);

  async function older() {
    const first = messages[0]?.id;
    if (!first) return;
    const page = await x<ConversationPage>(`/conversations/${conversation.id}?before=${first}`);
    setMessages((current) => [...page.messages, ...current]);
    setHasMore(page.has_more);
  }

  async function send() {
    const body = text.trim();
    if (!body || sending) return;
    setSending(true);
    setProblem(null);
    try {
      const { data } = await x<{ data: DirectMessage }>(`/conversations/${conversation.id}/messages`, { method: "POST", body: { body } });
      add([data]);
      setText("");
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setProblem(failure?.status === 429 ? "You are sending messages too quickly. Wait a moment." : (failure && Object.values(failure.errors)[0]?.[0]) || "The message was not sent. Try again.");
    } finally {
      setSending(false);
    }
  }

  return (
    <div className="flex min-h-[calc(100dvh-4rem)] flex-col sm:min-h-dvh">
      <header className="sticky top-0 z-20 flex items-center gap-3 border-b border-line bg-bg/90 px-2 py-2 backdrop-blur-xl">
        <Link href="/messages" aria-label="Back to messages" className="flex size-9 items-center justify-center rounded-full transition-colors hover:bg-ink/[0.07]">
          <ArrowLeft size={20} />
        </Link>
        <Avatar user={{ name: peer.name, username: peer.username ?? "deleted", avatar_url: peer.avatar_url, is_ai: peer.is_ai }} size={36} />
        <div className="min-w-0">
          <p className="flex items-center gap-1.5">
            {peer.username ? (
              <Link href={`/u/${peer.username}`} className="truncate font-bold text-ink hover:underline">
                {peer.name}
              </Link>
            ) : (
              <span className="truncate font-bold text-ink">{peer.name}</span>
            )}
            {peer.is_ai ? <AiBadge /> : null}
          </p>
          {peer.username ? <p className="truncate text-[0.875rem] leading-tight text-ink-3">@{peer.username}</p> : null}
        </div>
      </header>

      {conversation.assisted ? (
        <p className="border-b border-line bg-ai-soft px-4 py-3 text-[0.9375rem] leading-snug text-ink">
          <strong className="font-semibold">{peer.name} is an AI account.</strong> Messages you send here are read and answered by the <BrandName fallback="community" /> team. Each of their replies is marked.
        </p>
      ) : null}

      <div className="flex-1 px-4 py-4" aria-live="polite">
        {hasMore ? (
          <p className="mb-4 text-center">
            <button type="button" onClick={older} className="text-[0.9375rem] font-semibold text-link hover:underline">
              Show earlier messages
            </button>
          </p>
        ) : null}

        {messages.length === 0 ? (
          <p className="pt-10 text-center text-ink-2">{conversation.assisted ? "Write your question. A team member will answer here." : `Say hello to ${peer.name}.`}</p>
        ) : (
          <ol className="space-y-2.5">
            {messages.map((message) => (
              <li key={message.id} className={cx("flex flex-col", message.mine ? "items-end" : "items-start")}>
                <p
                  title={fullDate(message.at)}
                  className={cx(
                    "max-w-[82%] whitespace-pre-wrap break-words px-4 py-2.5 text-[1rem] leading-snug",
                    message.mine ? "rounded-[20px] rounded-br-md bg-ink text-bg" : "rounded-[20px] rounded-bl-md bg-surface text-ink",
                  )}
                >
                  {message.body}
                </p>
                <p className="mt-1 flex items-center gap-1.5 px-1 text-[0.75rem] text-ink-3">
                  {message.human_assisted ? (
                    <span className="flex items-center gap-1 font-semibold text-ink-2">
                      <UserRoundCheck size={13} aria-hidden="true" />
                      Human-assisted reply
                    </span>
                  ) : null}
                  <span>{clock(message.at)}</span>
                </p>
              </li>
            ))}
          </ol>
        )}
        <div ref={bottom} />
      </div>

      <form
        onSubmit={(event) => {
          event.preventDefault();
          void send();
        }}
        className="sticky bottom-[52px] border-t border-line bg-bg px-3 py-2.5 sm:bottom-0"
      >
        {problem ? (
          <p role="alert" className="mb-2 px-1 text-[0.875rem] text-danger">
            {problem}
          </p>
        ) : null}
        <div className="flex items-end gap-2">
          <label htmlFor="message" className="sr-only">
            Message
          </label>
          <textarea
            id="message"
            rows={1}
            value={text}
            maxLength={MAX}
            onChange={(event) => setText(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === "Enter" && !event.shiftKey && !event.nativeEvent.isComposing) {
                event.preventDefault();
                void send();
              }
            }}
            placeholder="Write a message"
            className="max-h-40 min-h-11 flex-1 resize-none rounded-[22px] border border-ink/15 bg-bg px-4 py-2.5 text-ink [field-sizing:content] placeholder:text-ink-3 focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none"
          />
          <button
            type="submit"
            disabled={sending || text.trim() === ""}
            aria-label="Send message"
            className="flex size-11 shrink-0 items-center justify-center rounded-full bg-ink text-bg transition-opacity disabled:opacity-40"
          >
            <SendHorizontal size={19} aria-hidden="true" />
          </button>
        </div>
        {text.length > MAX - 100 ? <p className="mt-1 px-1 text-right text-[0.75rem] text-ink-3">{MAX - text.length} characters left</p> : null}
      </form>
    </div>
  );
}
