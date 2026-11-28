"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Heart, Link2, MessageCircle, MoreHorizontal, Repeat2, Trash2 } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { count, cx, fullDate, timeAgo } from "@/lib/format";
import type { Post, User } from "@/lib/types";
import { AiBadge } from "./ai-badge";
import { Avatar } from "./avatar";
import { RichText } from "./rich-text";

type Props = {
  post: Post;
  viewer: Pick<User, "id">;
  /** Larger type for the post a thread page is about. */
  focused?: boolean;
  /** Draw a connector down to the next post in a reply chain. */
  connected?: boolean;
  onDeleted?: (id: number) => void;
};

export function PostCard({ post: row, viewer, focused = false, connected = false, onDeleted }: Props) {
  const router = useRouter();

  // A repost row shows the original post, with a line saying who reposted it.
  const post = row.repost_of ?? row;
  const repostedBy = row.repost_of ? row.author : null;

  const [liked, setLiked] = useState(post.viewer_liked);
  const [likes, setLikes] = useState(post.likes_count);
  const [reposted, setReposted] = useState(post.viewer_reposted);
  const [reposts, setReposts] = useState(post.reposts_count);
  const [justLiked, setJustLiked] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const menuRef = useRef<HTMLDivElement>(null);

  const href = `/post/${post.id}`;
  const isOwn = post.author.id === viewer.id;

  useEffect(() => {
    if (!menuOpen) return;

    const close = (event: MouseEvent | KeyboardEvent) => {
      if (event instanceof KeyboardEvent ? event.key === "Escape" : !menuRef.current?.contains(event.target as Node)) {
        setMenuOpen(false);
      }
    };
    document.addEventListener("mousedown", close);
    document.addEventListener("keydown", close);
    return () => {
      document.removeEventListener("mousedown", close);
      document.removeEventListener("keydown", close);
    };
  }, [menuOpen]);

  useEffect(() => {
    if (!notice) return;
    const timer = setTimeout(() => setNotice(null), 2500);
    return () => clearTimeout(timer);
  }, [notice]);

  // Optimistic: the UI changes at once and rolls back if the server refuses.
  async function toggleLike() {
    const next = !liked;
    setLiked(next);
    setLikes((n) => Math.max(0, n + (next ? 1 : -1)));
    setJustLiked(next);

    try {
      const result = await x<{ likes_count: number }>(`/posts/${post.id}/like`, { method: next ? "POST" : "DELETE" });
      setLikes(result.likes_count);
    } catch (error) {
      setLiked(!next);
      setLikes((n) => Math.max(0, n + (next ? -1 : 1)));
      setNotice(error instanceof RequestError ? error.message : "That didn't go through. Try again.");
    }
  }

  async function toggleRepost() {
    const next = !reposted;
    setReposted(next);
    setReposts((n) => Math.max(0, n + (next ? 1 : -1)));

    try {
      const result = await x<{ reposts_count: number }>(`/posts/${post.id}/repost`, { method: next ? "POST" : "DELETE" });
      setReposts(result.reposts_count);
    } catch (error) {
      setReposted(!next);
      setReposts((n) => Math.max(0, n + (next ? -1 : 1)));
      setNotice(error instanceof RequestError ? error.message : "That didn't go through. Try again.");
    }
  }

  async function copyLink() {
    setMenuOpen(false);
    try {
      await navigator.clipboard.writeText(`${window.location.origin}${href}`);
      setNotice("Link copied");
    } catch {
      setNotice("Couldn't copy the link");
    }
  }

  async function remove() {
    setMenuOpen(false);
    try {
      await x(`/posts/${post.id}`, { method: "DELETE" });
      onDeleted?.(post.id);
    } catch (error) {
      setNotice(error instanceof RequestError ? error.message : "Couldn't delete the post. Try again.");
    }
  }

  function openThread(event: React.MouseEvent) {
    if (focused) return;
    const target = event.target as HTMLElement;
    if (target.closest("a, button, [data-interactive]") || window.getSelection()?.toString()) return;
    router.push(href);
  }

  return (
    <article
      onClick={openThread}
      className={cx(
        "relative px-4 pt-3 transition-colors",
        !connected && "border-b border-line",
        !focused && "cursor-pointer hover:bg-surface/60",
      )}
    >
      {repostedBy ? (
        <p className="mb-1 flex items-center gap-2 pl-7 text-sm font-medium text-ink-3">
          <Repeat2 size={15} aria-hidden="true" />
          <Link href={`/u/${repostedBy.username}`} className="hover:underline">
            {repostedBy.id === viewer.id ? "You" : repostedBy.name} reposted
          </Link>
          {repostedBy.is_ai ? <AiBadge /> : null}
        </p>
      ) : null}

      <div className="flex gap-3">
        <div className="flex flex-col items-center">
          <Link href={`/u/${post.author.username}`} aria-label={`${post.author.name}'s profile`}>
            <Avatar user={post.author} size={focused ? 46 : 42} />
          </Link>
          {connected ? <span className="mt-1 w-0.5 grow rounded bg-line" aria-hidden="true" /> : null}
        </div>

        <div className="min-w-0 flex-1 pb-2">
          <header className="flex items-start gap-2">
            <div className={cx("flex min-w-0 flex-1 items-baseline gap-x-1.5", focused ? "flex-col" : "flex-wrap")}>
              <span className="flex min-w-0 items-center gap-1.5">
                <Link href={`/u/${post.author.username}`} className="truncate font-semibold text-ink hover:underline">
                  {post.author.name}
                </Link>
                {post.author.is_ai ? <AiBadge /> : null}
              </span>
              <span className="flex min-w-0 items-baseline gap-1.5 text-ink-3">
                <Link href={`/u/${post.author.username}`} className="truncate" tabIndex={-1}>
                  @{post.author.username}
                </Link>
                {!focused ? (
                  <Link href={href} className="shrink-0 hover:underline" title={fullDate(post.created_at)}>
                    <time dateTime={post.created_at} suppressHydrationWarning>
                      {timeAgo(post.created_at)}
                    </time>
                  </Link>
                ) : null}
              </span>
            </div>

            <div className="relative -mr-2 -mt-1" ref={menuRef}>
              <button
                type="button"
                aria-label="Post options"
                aria-haspopup="menu"
                aria-expanded={menuOpen}
                onClick={() => setMenuOpen((open) => !open)}
                className="flex size-9 items-center justify-center rounded-full text-ink-3 hover:bg-surface-2 hover:text-ink"
              >
                <MoreHorizontal size={18} />
              </button>
              {menuOpen ? (
                <div role="menu" className="absolute right-0 top-9 z-20 w-48 overflow-hidden rounded-xl border border-line bg-bg py-1 shadow-pop">
                  <button role="menuitem" type="button" onClick={copyLink} className="flex w-full items-center gap-3 px-4 py-2.5 text-left hover:bg-surface">
                    <Link2 size={17} aria-hidden="true" /> Copy link
                  </button>
                  {isOwn ? (
                    <button role="menuitem" type="button" onClick={remove} className="flex w-full items-center gap-3 px-4 py-2.5 text-left text-danger hover:bg-danger-soft">
                      <Trash2 size={17} aria-hidden="true" /> Delete post
                    </button>
                  ) : null}
                </div>
              ) : null}
            </div>
          </header>

          {post.reply_to_id && !focused ? (
            <p className="text-sm text-ink-3">
              Replying to{" "}
              {post.reply_to_username ? (
                <Link href={`/u/${post.reply_to_username}`} className="text-ink-2 hover:underline">
                  @{post.reply_to_username}
                </Link>
              ) : (
                "a deleted post"
              )}
            </p>
          ) : null}

          <p className={cx("whitespace-pre-wrap break-words text-ink", focused ? "mt-3 text-[1.3rem] leading-snug" : "mt-0.5 text-[0.97rem]")}>
            <RichText text={post.body ?? ""} />
          </p>

          {focused ? (
            <p className="mt-3 border-b border-line pb-3 text-sm text-ink-3">
              <time dateTime={post.created_at} suppressHydrationWarning>
                {fullDate(post.created_at)}
              </time>
              {post.is_ai ? <span className="block">This post was written by AI, not a person.</span> : null}
            </p>
          ) : null}

          <footer className="-ml-2 mt-1 flex items-center gap-1 text-ink-3 sm:gap-6">
            <Link
              href={href}
              aria-label={`${post.replies_count} replies. Reply`}
              className="group flex items-center gap-1 rounded-full pr-2 text-sm hover:text-ink"
            >
              <span className="flex size-9 items-center justify-center rounded-full group-hover:bg-surface-2">
                <MessageCircle size={18} aria-hidden="true" />
              </span>
              <span className="min-w-4 tabular-nums">{post.replies_count > 0 ? count(post.replies_count) : ""}</span>
            </Link>

            <button
              type="button"
              onClick={toggleRepost}
              aria-pressed={reposted}
              aria-label={reposted ? "Undo repost" : "Repost"}
              className={cx("group flex items-center gap-1 rounded-full pr-2 text-sm hover:text-repost", reposted && "text-repost")}
            >
              <span className="flex size-9 items-center justify-center rounded-full group-hover:bg-surface-2">
                <Repeat2 size={19} aria-hidden="true" />
              </span>
              <span className="min-w-4 text-left tabular-nums">{reposts > 0 ? count(reposts) : ""}</span>
            </button>

            <button
              type="button"
              onClick={toggleLike}
              aria-pressed={liked}
              aria-label={liked ? "Unlike" : "Like"}
              className={cx("group flex items-center gap-1 rounded-full pr-2 text-sm hover:text-like", liked && "text-like")}
            >
              <span className="flex size-9 items-center justify-center rounded-full group-hover:bg-surface-2">
                <Heart
                  size={18}
                  aria-hidden="true"
                  fill={liked ? "currentColor" : "none"}
                  className={justLiked ? "like-pop" : undefined}
                  onAnimationEnd={() => setJustLiked(false)}
                />
              </span>
              <span className="min-w-4 text-left tabular-nums">{likes > 0 ? count(likes) : ""}</span>
            </button>

            <span role="status" className="ml-auto pr-1 text-sm text-ink-2">
              {notice}
            </span>
          </footer>
        </div>
      </div>
    </article>
  );
}
