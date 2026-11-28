"use client";

import { useEffect, useRef, useState } from "react";
import { x, RequestError } from "@/lib/client";
import { POST_MAX_LENGTH } from "@/lib/config";
import { cx } from "@/lib/format";
import type { Post, ReplyPolicy, User } from "@/lib/types";
import { Avatar } from "./avatar";
import { Button } from "./ui";

const POLICIES: Array<{ value: ReplyPolicy; label: string }> = [
  { value: "everyone", label: "Everyone can reply" },
  { value: "following", label: "Accounts you follow can reply" },
  { value: "mentioned", label: "Only accounts you mention can reply" },
];

type Props = {
  me: Pick<User, "name" | "username" | "avatar_url" | "is_ai">;
  replyTo?: { id: number; username: string };
  onPosted: (post: Post) => void;
  autoFocus?: boolean;
};

export function Composer({ me, replyTo, onPosted, autoFocus = false }: Props) {
  const [body, setBody] = useState("");
  const [policy, setPolicy] = useState<ReplyPolicy>("everyone");
  const [sending, setSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const textarea = useRef<HTMLTextAreaElement>(null);

  const remaining = POST_MAX_LENGTH - body.length;
  const canPost = body.trim().length > 0 && remaining >= 0 && !sending;

  useEffect(() => {
    if (autoFocus || window.location.hash === "#compose") {
      textarea.current?.focus();
    }
  }, [autoFocus]);

  // Grow with the text instead of scrolling inside a small box.
  useEffect(() => {
    const element = textarea.current;
    if (!element) return;
    element.style.height = "auto";
    element.style.height = `${element.scrollHeight}px`;
  }, [body]);

  async function submit() {
    if (!canPost) return;
    setSending(true);
    setError(null);

    try {
      const { data } = await x<{ data: Post }>("/posts", {
        method: "POST",
        body: { body, reply_to_id: replyTo?.id, reply_policy: replyTo ? undefined : policy },
      });
      setBody("");
      setPolicy("everyone");
      onPosted(data);
    } catch (caught) {
      setError(caught instanceof RequestError ? (caught.field("body") ?? caught.message) : "Couldn't post. Try again.");
    } finally {
      setSending(false);
    }
  }

  return (
    <form
      id="compose"
      onSubmit={(event) => {
        event.preventDefault();
        submit();
      }}
      className="flex gap-3 border-b border-line px-4 py-3"
    >
      <Avatar user={me} size={42} />

      <div className="min-w-0 flex-1">
        <label htmlFor={replyTo ? `reply-${replyTo.id}` : "new-post"} className="sr-only">
          {replyTo ? `Reply to @${replyTo.username}` : "New post"}
        </label>
        <textarea
          ref={textarea}
          id={replyTo ? `reply-${replyTo.id}` : "new-post"}
          value={body}
          rows={replyTo ? 1 : 2}
          onChange={(event) => setBody(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter" && (event.metaKey || event.ctrlKey)) {
              event.preventDefault();
              submit();
            }
          }}
          placeholder={replyTo ? `Reply to @${replyTo.username}` : "What are you watching today?"}
          className="block w-full resize-none bg-transparent py-2 text-[1.1rem] text-ink placeholder:text-ink-3 focus:outline-none"
        />

        {error ? (
          <p role="alert" className="mb-2 text-sm text-danger">
            {error}
          </p>
        ) : null}

        <div className="flex flex-wrap items-center justify-between gap-2">
          {replyTo ? (
            <span />
          ) : (
            <select
              aria-label="Who can reply"
              value={policy}
              onChange={(event) => setPolicy(event.target.value as ReplyPolicy)}
              className="-ml-2 h-8 max-w-full rounded-full bg-transparent px-2 text-sm font-medium text-ink-2 hover:bg-surface"
            >
              {POLICIES.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          )}

          <div className="ml-auto flex items-center gap-3">
            {remaining <= 60 ? (
              <span className={cx("text-sm tabular-nums", remaining < 0 ? "font-semibold text-danger" : "text-ink-3")} aria-live="polite">
                {remaining < 0 ? `${-remaining} over the limit` : `${remaining} left`}
              </span>
            ) : null}
            <Button type="submit" size="sm" disabled={!canPost}>
              {sending ? "Posting…" : replyTo ? "Reply" : "Post"}
            </Button>
          </div>
        </div>
      </div>
    </form>
  );
}
