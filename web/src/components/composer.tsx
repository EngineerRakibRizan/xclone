"use client";

import { useEffect, useRef, useState } from "react";
import { AtSign, Globe, ImagePlus, UserCheck, X as XIcon, type LucideIcon } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { MEDIA_ENABLED, POST_MAX_LENGTH } from "@/lib/config";
import { cx } from "@/lib/format";
import type { Post, PostMediaItem, ReplyPolicy, User } from "@/lib/types";
import { Avatar } from "./avatar";
import { Button } from "./ui";

const POLICIES: Array<{ value: ReplyPolicy; label: string; icon: LucideIcon }> = [
  { value: "everyone", label: "Everyone can reply", icon: Globe },
  { value: "following", label: "Accounts you follow can reply", icon: UserCheck },
  { value: "mentioned", label: "Only accounts you mention can reply", icon: AtSign },
];

type Props = {
  me: Pick<User, "name" | "username" | "avatar_url" | "is_ai">;
  replyTo?: { id: number; username: string };
  onPosted: (post: Post) => void;
  autoFocus?: boolean;
};

/** A ring that fills as the post approaches the length limit. */
function LengthMeter({ length }: { length: number }) {
  const remaining = POST_MAX_LENGTH - length;
  const radius = 9;
  const circumference = 2 * Math.PI * radius;
  const progress = Math.min(1, length / POST_MAX_LENGTH);
  const colour = remaining < 0 ? "var(--danger)" : remaining <= 20 ? "var(--accent)" : "var(--link)";

  return (
    <span className="flex items-center gap-2" aria-live="polite">
      {remaining <= 20 ? (
        <span className={cx("text-[0.8125rem] tabular-nums", remaining < 0 ? "font-bold text-danger" : "text-ink-3")}>
          {remaining}
          <span className="sr-only">{remaining < 0 ? " characters over the limit" : " characters left"}</span>
        </span>
      ) : null}
      <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" className="-rotate-90">
        <circle cx="12" cy="12" r={radius} fill="none" stroke="var(--surface-2)" strokeWidth="2.5" />
        <circle
          cx="12"
          cy="12"
          r={radius}
          fill="none"
          stroke={colour}
          strokeWidth="2.5"
          strokeLinecap="round"
          strokeDasharray={circumference}
          strokeDashoffset={circumference * (1 - progress)}
          className="transition-[stroke-dashoffset] duration-150"
        />
      </svg>
    </span>
  );
}

export function Composer({ me, replyTo, onPosted, autoFocus = false }: Props) {
  const [body, setBody] = useState("");
  const [policy, setPolicy] = useState<ReplyPolicy>("everyone");
  const [sending, setSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const textarea = useRef<HTMLTextAreaElement>(null);
  const fileInput = useRef<HTMLInputElement>(null);
  const [media, setMedia] = useState<Array<PostMediaItem & { id: number }>>([]);
  const [uploading, setUploading] = useState(false);

  const remaining = POST_MAX_LENGTH - body.length;
  const canPost = body.trim().length > 0 && remaining >= 0 && !sending && !uploading;

  // Pictures are uploaded as they are chosen, so posting is instant.
  async function addFiles(files: FileList | null) {
    if (!files || files.length === 0 || replyTo) return;
    const room = 4 - media.length;
    const chosen = Array.from(files).slice(0, room);
    if (chosen.length === 0) return;

    setUploading(true);
    setError(null);
    try {
      for (const file of chosen) {
        const form = new FormData();
        form.append("file", file);
        const { data } = await x<{ data: PostMediaItem & { id: number } }>("/media", { method: "POST", body: form });
        setMedia((current) => [...current, data]);
      }
    } catch (caught) {
      setError(caught instanceof RequestError ? (caught.field("file") ?? caught.message) : "Couldn't upload that picture.");
    } finally {
      setUploading(false);
      if (fileInput.current) fileInput.current.value = "";
    }
  }
  const PolicyIcon = POLICIES.find((option) => option.value === policy)?.icon ?? Globe;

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
        body: { body, reply_to_id: replyTo?.id, reply_policy: replyTo ? undefined : policy, media_ids: media.map((m) => m.id) },
      });
      setBody("");
      setPolicy("everyone");
      setMedia([]);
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
      className="flex gap-3 border-b border-line px-4 pb-2 pt-3"
    >
      <Avatar user={me} size={40} />

      <div className="min-w-0 flex-1">
        <label htmlFor={replyTo ? `reply-${replyTo.id}` : "new-post"} className="sr-only">
          {replyTo ? `Reply to @${replyTo.username}` : "New post"}
        </label>
        <textarea
          ref={textarea}
          id={replyTo ? `reply-${replyTo.id}` : "new-post"}
          value={body}
          rows={1}
          onChange={(event) => setBody(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter" && (event.metaKey || event.ctrlKey)) {
              event.preventDefault();
              submit();
            }
          }}
          placeholder={replyTo ? "Post your reply" : "What are you watching today?"}
          className="block min-h-[44px] w-full resize-none bg-transparent py-2 text-[1.25rem] leading-snug text-ink placeholder:text-ink-3 focus:outline-none"
        />

        {error ? (
          <p role="alert" className="mb-2 text-[0.875rem] text-danger">
            {error}
          </p>
        ) : null}

        {media.length > 0 ? (
          <div className={cx("mb-2 grid gap-1.5 overflow-hidden rounded-2xl", media.length === 1 ? "grid-cols-1" : "grid-cols-2")}>
            {media.map((item) => (
              <div key={item.id} className="group relative overflow-hidden rounded-xl border border-line">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={item.url} alt="" className="aspect-video w-full object-cover" />
                <button
                  type="button"
                  onClick={() => setMedia((current) => current.filter((m) => m.id !== item.id))}
                  aria-label="Remove picture"
                  className="absolute right-1.5 top-1.5 flex size-7 items-center justify-center rounded-full bg-black/60 text-white transition-colors hover:bg-black/80"
                >
                  <XIcon size={16} />
                </button>
              </div>
            ))}
          </div>
        ) : null}

        {!replyTo ? (
          <div className="relative -ml-2.5 mb-2 inline-flex h-7 max-w-full items-center gap-1.5 rounded-full px-2.5 text-[0.875rem] font-bold text-link transition-colors hover:bg-link/10">
            <PolicyIcon size={15} strokeWidth={2.4} aria-hidden="true" />
            <select
              aria-label="Who can reply"
              value={policy}
              onChange={(event) => setPolicy(event.target.value as ReplyPolicy)}
              className="max-w-full cursor-pointer appearance-none truncate bg-transparent font-bold focus:outline-none"
            >
              {POLICIES.map((option) => (
                <option key={option.value} value={option.value} className="bg-bg font-normal text-ink">
                  {option.label}
                </option>
              ))}
            </select>
          </div>
        ) : null}

        <div className={cx("flex items-center gap-3 pt-2", !replyTo && "border-t border-line")}>
          {MEDIA_ENABLED && !replyTo ? (
            <>
              <input ref={fileInput} type="file" accept="image/*" multiple hidden onChange={(event) => addFiles(event.target.files)} />
              <button
                type="button"
                onClick={() => fileInput.current?.click()}
                disabled={media.length >= 4 || uploading}
                aria-label="Add pictures"
                className="-ml-1.5 flex size-9 items-center justify-center rounded-full text-link transition-colors hover:bg-link/10 disabled:opacity-40"
              >
                <ImagePlus size={20} strokeWidth={2} aria-hidden="true" />
              </button>
            </>
          ) : null}
          <span className="ml-auto flex items-center gap-3">
            {uploading ? <span className="text-[0.8125rem] text-ink-3">Uploading…</span> : null}
            {body.length > 0 ? <LengthMeter length={body.length} /> : null}
            <Button type="submit" disabled={!canPost}>
              {sending ? "Posting…" : replyTo ? "Reply" : "Post"}
            </Button>
          </span>
        </div>
      </div>
    </form>
  );
}
