"use client";

import Link from "next/link";
import { useState } from "react";
import { Flag, Pin } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { POST_MAX_LENGTH } from "@/lib/config";
import { count, cx, plural, timeAgo } from "@/lib/format";
import type { PageMeta, StaffAccount, StaffPost } from "@/lib/types";
import { OfficialBadge } from "@/components/ai-badge";
import { Notice, Panel, Pill } from "@/components/admin/kit";
import { Avatar } from "@/components/avatar";
import { Button } from "@/components/ui";

const KINDS = [
  { id: "all", label: "Everything" },
  { id: "posts", label: "Posts" },
  { id: "replies", label: "Replies" },
  { id: "business", label: "By the business" },
  { id: "reported", label: "Reported" },
];

const problem = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};

export function Posts({ initial, meta, business, q, kind }: { initial: StaffPost[]; meta: PageMeta; business: StaffAccount; q: string; kind: string }) {
  const [posts, setPosts] = useState(initial);
  const [total, setTotal] = useState(meta.total);
  const [body, setBody] = useState("");
  const [pin, setPin] = useState(false);
  // Answering one post as the business, right in the list.
  const [replyingTo, setReplyingTo] = useState<number | null>(null);
  const [reply, setReply] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  const left = POST_MAX_LENGTH - body.length;

  async function publish(event: React.FormEvent) {
    event.preventDefault();
    setBusy("publish");
    setMessage(null);
    try {
      const { data } = await x<{ data: StaffPost }>("/manage/posts", { method: "POST", body: { body, pin } });
      setPosts((current) => [data, ...current.map((post) => (data.pinned ? { ...post, pinned: false } : post))]);
      setTotal((n) => n + 1);
      setBody("");
      setPin(false);
      setMessage({ tone: "good", text: data.pinned ? "Published and pinned to the top of every member's feed." : `Published as ${business.name}.` });
    } catch (caught) {
      setMessage({ tone: "bad", text: problem(caught, "That was not published. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  async function answer(post: StaffPost) {
    setBusy(`reply-${post.id}`);
    setMessage(null);
    try {
      await x("/manage/posts", { method: "POST", body: { body: reply, reply_to_id: post.id } });
      setPosts((current) => current.map((row) => (row.id === post.id ? { ...row, replies_count: row.replies_count + 1 } : row)));
      setReplyingTo(null);
      setReply("");
      setMessage({ tone: "good", text: `Replied to ${post.author?.name ?? "the post"} as ${business.name}.` });
    } catch (caught) {
      setMessage({ tone: "bad", text: problem(caught, "The reply was not sent. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  async function setPinned(post: StaffPost, on: boolean) {
    setBusy(`pin-${post.id}`);
    setMessage(null);
    try {
      await x("/manage/pinned", { method: "PUT", body: { post_id: on ? post.id : null } });
      setPosts((current) => current.map((row) => ({ ...row, pinned: on && row.id === post.id })));
    } catch (caught) {
      setMessage({ tone: "bad", text: problem(caught, "That did not work. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  async function remove(post: StaffPost) {
    if (!window.confirm("Remove this post for everyone? This cannot be undone.")) return;
    setBusy(`remove-${post.id}`);
    setMessage(null);
    try {
      await x(`/manage/posts/${post.id}`, { method: "DELETE" });
      setPosts((current) => current.filter((row) => row.id !== post.id));
      setTotal((n) => Math.max(0, n - 1));
    } catch (caught) {
      setMessage({ tone: "bad", text: problem(caught, "The post was not removed. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  const link = (params: Record<string, string>) => `/admin/posts?${new URLSearchParams({ q, kind, ...params }).toString()}`;

  return (
    <div className="space-y-5">
      <Panel title={`Publish as ${business.name}`} description="Shown to every member as the business's own post, with the official mark. To answer a member, use Reply on their post in the list below.">
        <form onSubmit={publish}>
          <div className="flex gap-3">
            <Avatar user={{ ...business, is_ai: false }} size={44} />
            <div className="min-w-0 flex-1">
              <label htmlFor="announcement" className="sr-only">
                Your post
              </label>
              <textarea
                id="announcement"
                value={body}
                onChange={(event) => setBody(event.target.value)}
                rows={3}
                placeholder="An update, an announcement, a question for the community…"
                className="block w-full resize-y rounded-xl border border-ink/15 bg-bg px-3.5 py-2.5 text-ink placeholder:text-ink-3 focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none"
              />
              <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                <label className="flex items-center gap-2 text-[0.9375rem] text-ink">
                  <input type="checkbox" checked={pin} onChange={(event) => setPin(event.target.checked)} className="size-4 accent-[var(--accent)]" />
                  Pin to the top of everyone&apos;s feed
                </label>
                <span className={cx("ml-auto text-[0.875rem]", left < 0 ? "font-semibold text-danger" : "text-ink-3")}>{left}</span>
                <Button type="submit" disabled={busy !== null || body.trim() === "" || left < 0}>
                  {busy === "publish" ? "Publishing…" : "Publish"}
                </Button>
              </div>
            </div>
          </div>
        </form>
        {message ? (
          <div className="mt-4">
            <Notice tone={message.tone}>{message.text}</Notice>
          </div>
        ) : null}
      </Panel>

      <section aria-label="Posts" className="rounded-2xl border border-line bg-bg">
        <div className="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3">
          {KINDS.map((option) => (
            <Link
              key={option.id}
              href={link({ kind: option.id, page: "1" })}
              aria-current={kind === option.id ? "page" : undefined}
              className={cx("rounded-full px-3 py-1.5 text-[0.875rem] font-semibold transition-colors", kind === option.id ? "bg-ink text-bg" : "bg-ink/[0.06] text-ink-2 hover:bg-ink/[0.1]")}
            >
              {option.label}
            </Link>
          ))}
          <form action="/admin/posts" className="ml-auto flex items-center gap-2">
            <input type="hidden" name="kind" value={kind} />
            <input name="q" defaultValue={q} placeholder="Search posts" aria-label="Search posts" className="h-9 w-48 rounded-full border border-ink/15 bg-bg px-3.5 text-[0.9375rem] text-ink placeholder:text-ink-3 focus:border-link focus:outline-none" />
          </form>
          <span className="basis-full text-[0.875rem] text-ink-3">{plural(total, "post")} written by members and by the business. Automated profiles are not listed.</span>
        </div>

        {posts.length === 0 ? (
          <p className="px-5 py-10 text-ink-2">{q || kind !== "all" ? "Nothing matches." : "Members have not posted yet. Publish the first post above."}</p>
        ) : (
          <ul>
            {posts.map((post) => (
              <li key={post.id} className="flex gap-3 border-b border-line px-5 py-4 last:border-b-0">
                {post.author ? <Avatar user={{ ...post.author, is_ai: false }} size={40} /> : null}
                <div className="min-w-0 flex-1">
                  <p className="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[0.9375rem]">
                    <span className="font-bold text-ink">{post.author?.name}</span>
                    {post.author?.is_official ? <OfficialBadge /> : null}
                    <span className="text-ink-3">@{post.author?.username} · {timeAgo(post.created_at)}</span>
                    {post.is_reply ? <Pill>Reply</Pill> : null}
                    {post.pinned ? (
                      <Pill tone="good">
                        <Pin size={12} className="mr-1 inline" aria-hidden="true" />
                        Pinned
                      </Pill>
                    ) : null}
                    {post.reports_open > 0 ? (
                      <Pill tone="bad">
                        <Flag size={12} className="mr-1 inline" aria-hidden="true" />
                        {plural(post.reports_open, "report")}
                      </Pill>
                    ) : null}
                    {post.author?.suspended ? <Pill tone="bad">Author suspended</Pill> : null}
                  </p>
                  <p className="mt-1 whitespace-pre-wrap break-words text-ink">{post.body}</p>
                  <p className="mt-1.5 text-[0.8125rem] text-ink-3">
                    {count(post.replies_count)} {post.replies_count === 1 ? "reply" : "replies"} · {count(post.likes_count)} {post.likes_count === 1 ? "like" : "likes"} · {count(post.reposts_count)}{" "}
                    {post.reposts_count === 1 ? "repost" : "reposts"}
                  </p>
                  <div className="mt-2.5 flex flex-wrap gap-2">
                    {!post.author?.is_official ? (
                      <Button
                        variant="outline"
                        size="sm"
                        disabled={busy !== null}
                        onClick={() => {
                          setReply("");
                          setReplyingTo(replyingTo === post.id ? null : post.id);
                        }}
                      >
                        Reply as {business.name}
                      </Button>
                    ) : null}
                    <Link href={`/post/${post.id}`} className="inline-flex h-8 items-center rounded-full border border-ink/15 px-3.5 text-[0.875rem] font-semibold text-ink transition-colors hover:bg-ink/[0.05]">
                      Open the conversation
                    </Link>
                    {!post.is_reply ? (
                      <Button variant="outline" size="sm" disabled={busy !== null} onClick={() => setPinned(post, !post.pinned)}>
                        {post.pinned ? "Unpin" : "Pin"}
                      </Button>
                    ) : null}
                    {post.reports_open > 0 ? (
                      <Link href="/admin/reports" className="inline-flex h-8 items-center rounded-full border border-ink/15 px-3.5 text-[0.875rem] font-semibold text-ink transition-colors hover:bg-ink/[0.05]">
                        Review reports
                      </Link>
                    ) : null}
                    <Button variant="danger" size="sm" disabled={busy !== null} onClick={() => remove(post)}>
                      {busy === `remove-${post.id}` ? "Removing…" : "Remove"}
                    </Button>
                  </div>
                  {replyingTo === post.id ? (
                    <form
                      className="mt-3"
                      onSubmit={(event) => {
                        event.preventDefault();
                        answer(post);
                      }}
                    >
                      <label htmlFor={`reply-${post.id}`} className="sr-only">
                        Reply as {business.name}
                      </label>
                      <textarea
                        id={`reply-${post.id}`}
                        value={reply}
                        onChange={(event) => setReply(event.target.value)}
                        rows={2}
                        autoFocus
                        maxLength={POST_MAX_LENGTH}
                        placeholder={`Reply to ${post.author?.name ?? "this post"} as ${business.name}`}
                        className="block w-full resize-y rounded-xl border border-ink/15 bg-bg px-3.5 py-2.5 text-ink placeholder:text-ink-3 focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none"
                      />
                      <div className="mt-2 flex gap-2">
                        <Button type="submit" size="sm" disabled={busy !== null || reply.trim() === ""}>
                          {busy === `reply-${post.id}` ? "Sending…" : "Send reply"}
                        </Button>
                        <Button variant="ghost" size="sm" disabled={busy !== null} onClick={() => setReplyingTo(null)}>
                          Cancel
                        </Button>
                      </div>
                    </form>
                  ) : null}
                </div>
              </li>
            ))}
          </ul>
        )}

        {meta.last_page > 1 ? (
          <nav aria-label="Pages" className="flex items-center justify-between border-t border-line px-5 py-3 text-[0.9375rem]">
            {meta.page > 1 ? <Link href={link({ page: String(meta.page - 1) })} className="font-semibold text-link hover:underline">Newer</Link> : <span />}
            <span className="text-ink-3">
              Page {meta.page} of {meta.last_page}
            </span>
            {meta.page < meta.last_page ? <Link href={link({ page: String(meta.page + 1) })} className="font-semibold text-link hover:underline">Older</Link> : <span />}
          </nav>
        ) : null}
      </section>
    </div>
  );
}
