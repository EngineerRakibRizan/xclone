"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Bookmark, ChartNoAxesColumn, Flag, Heart, Link2, MessageCircle, MoreHorizontal, Pin, Repeat2, Share, ShieldX, Trash2, type LucideIcon } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { count, cx, fullDate, timeAgo } from "@/lib/format";
import type { Post, User } from "@/lib/types";
import { reportView } from "@/lib/views";
import { AccountMark } from "./ai-badge";
import { Avatar } from "./avatar";
import { EventCard } from "./event-card";
import { PostMedia } from "./post-media";
import { RichText } from "./rich-text";

type Props = {
  post: Post;
  viewer: Pick<User, "id"> & { role?: string };
  /** Larger type for the post a thread page is about. */
  focused?: boolean;
  /** Draw a connector down to the next post in a reply chain. */
  connected?: boolean;
  /** Fade in: used for posts that arrive while the page is open. */
  fresh?: boolean;
  onDeleted?: (id: number) => void;
  /** The business's pinned announcement. */
  pinned?: boolean;
  /** Leave out the headline card: the page is already about that story. */
  hideEvent?: boolean;
};

/** A feed post longer than this is cut short, with a way to read the rest. */
const LONG_CHARS = 300;
const LONG_LINES = 9;

/** The opening of a long post, cut at the end of a word. */
function opening(body: string): string {
  let cut = body.split("\n").slice(0, LONG_LINES).join("\n");

  if (cut.length > LONG_CHARS) {
    cut = cut.slice(0, 280);
    const space = cut.lastIndexOf(" ");
    if (space > 200) cut = cut.slice(0, space);
  }

  // No full stop or comma left hanging before the dots.
  return `${cut.replace(/[\s.,;:!?]+$/, "")}…`;
}

type Tone = "link" | "repost" | "like";

const TONES: Record<Tone, { text: string; hover: string; halo: string }> = {
  link: { text: "text-link", hover: "hover:text-link", halo: "group-hover:bg-link/10" },
  repost: { text: "text-repost", hover: "hover:text-repost", halo: "group-hover:bg-repost/10" },
  like: { text: "text-like", hover: "hover:text-like", halo: "group-hover:bg-like/10" },
};

function Action({
  icon: Icon,
  tone,
  active = false,
  value,
  label,
  onClick,
  href,
  iconClass,
  onIconAnimationEnd,
  solid = false,
}: {
  icon: LucideIcon;
  tone: Tone;
  active?: boolean;
  value?: number;
  label: string;
  onClick?: () => void;
  href?: string;
  iconClass?: string;
  onIconAnimationEnd?: () => void;
  /** Draw the icon solid while active. */
  solid?: boolean;
}) {
  const className = cx("group -ml-2 flex items-center text-ink-3 transition-colors", TONES[tone].hover, active && TONES[tone].text);
  const inner = (
    <>
      <span className={cx("flex size-[34px] items-center justify-center rounded-full transition-colors", TONES[tone].halo)}>
        <Icon size={18} strokeWidth={1.9} aria-hidden="true" fill={active && (solid || tone === "like") ? "currentColor" : "none"} className={iconClass} onAnimationEnd={onIconAnimationEnd} />
      </span>
      {value !== undefined ? <span className="min-w-[2ch] pl-0.5 text-[0.8125rem] tabular-nums">{value ? count(value) : ""}</span> : null}
    </>
  );

  return href ? (
    <Link href={href} aria-label={label} className={className}>
      {inner}
    </Link>
  ) : (
    <button type="button" onClick={onClick} aria-label={label} aria-pressed={tone === "link" ? undefined : active} className={className}>
      {inner}
    </button>
  );
}

const REPORT_REASONS = [
  { id: "spam", label: "Spam or advertising" },
  { id: "scam", label: "A scam or fraud" },
  { id: "abuse", label: "Abuse or harassment" },
  { id: "wrong", label: "False or misleading" },
  { id: "other", label: "Something else" },
];

export function PostCard({ post: row, viewer, focused = false, connected = false, fresh = false, onDeleted, pinned = false, hideEvent = false }: Props) {
  const router = useRouter();

  // A repost row shows the original post, with a line saying who reposted it.
  const post = row.repost_of ?? row;
  const repostedBy = row.repost_of ? row.author : null;

  const [liked, setLiked] = useState(post.viewer_liked);
  const [likes, setLikes] = useState(post.likes_count);
  const [reposted, setReposted] = useState(post.viewer_reposted);
  const [reposts, setReposts] = useState(post.reposts_count);
  const [justLiked, setJustLiked] = useState(false);
  const [saved, setSaved] = useState(post.viewer_bookmarked ?? false);
  const [expanded, setExpanded] = useState(false);
  const cardRef = useRef<HTMLElement>(null);
  const [menuOpen, setMenuOpen] = useState(false);
  const [reporting, setReporting] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const menuRef = useRef<HTMLDivElement>(null);

  const href = `/post/${post.id}`;
  const isOwn = post.author.id === viewer.id;
  // The community's team can remove posts made inside it.
  const canModerate = (viewer.role === "network_admin" || viewer.role === "operator") && !isOwn && post.is_shared === false;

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

  // Count a view once the post has really been on screen, not merely loaded.
  useEffect(() => {
    const card = cardRef.current;
    if (!card || typeof IntersectionObserver === "undefined") return;

    let timer: ReturnType<typeof setTimeout> | null = null;
    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          timer ??= setTimeout(() => {
            reportView(post.id);
            observer.disconnect();
          }, 600);
        } else if (timer) {
          clearTimeout(timer);
          timer = null;
        }
      },
      { threshold: 0.5 },
    );
    observer.observe(card);

    return () => {
      observer.disconnect();
      if (timer) clearTimeout(timer);
    };
  }, [post.id]);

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

  async function toggleSaved() {
    const next = !saved;
    setSaved(next);

    try {
      await x(`/posts/${post.id}/bookmark`, { method: next ? "POST" : "DELETE" });
      setNotice(next ? "Saved to your bookmarks" : "Removed from your bookmarks");
    } catch (error) {
      setSaved(!next);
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

  async function report(reason: string) {
    setMenuOpen(false);
    setReporting(false);
    try {
      const result = await x<{ message: string }>(`/posts/${post.id}/report`, { method: "POST", body: { reason } });
      setNotice(result.message);
    } catch (error) {
      setNotice(error instanceof RequestError ? error.message : "Couldn't send the report. Try again.");
    }
  }

  async function moderate() {
    setMenuOpen(false);
    try {
      await x(`/manage/posts/${post.id}`, { method: "DELETE" });
      onDeleted?.(post.id);
    } catch (error) {
      setNotice(error instanceof RequestError ? error.message : "Couldn't remove the post. Try again.");
    }
  }

  function openThread(event: React.MouseEvent) {
    if (focused) return;
    const target = event.target as HTMLElement;
    if (target.closest("a, button, [data-interactive]") || window.getSelection()?.toString()) return;
    router.push(href);
  }

  const authorLine = (
    <>
      <span className="flex min-w-0 items-center gap-1">
        <Link href={`/u/${post.author.username}`} className="truncate font-bold text-ink hover:underline">
          {post.author.name}
        </Link>
        <AccountMark user={post.author} />
      </span>
      <span className="flex min-w-0 items-baseline gap-1 text-ink-3">
        <Link href={`/u/${post.author.username}`} className="truncate" tabIndex={-1}>
          @{post.author.username}
        </Link>
        {!focused ? (
          <>
            <span aria-hidden="true">·</span>
            <Link href={href} className="shrink-0 hover:underline" title={fullDate(post.created_at)}>
              <time dateTime={post.created_at} suppressHydrationWarning>
                {timeAgo(post.created_at)}
              </time>
            </Link>
          </>
        ) : null}
      </span>
    </>
  );

  const menu = (
    <div className="relative -mr-2 -mt-1.5 shrink-0" ref={menuRef}>
      <button
        type="button"
        aria-label="Post options"
        aria-haspopup="menu"
        aria-expanded={menuOpen}
        onClick={() => {
          setReporting(false);
          setMenuOpen((open) => !open);
        }}
        className="flex size-[34px] items-center justify-center rounded-full text-ink-3 transition-colors hover:bg-link/10 hover:text-link"
      >
        <MoreHorizontal size={18} />
      </button>
      {menuOpen ? (
        <div role="menu" className="absolute right-0 top-8 z-20 w-56 overflow-hidden rounded-2xl bg-bg py-1 shadow-pop">
          <button role="menuitem" type="button" onClick={copyLink} className="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold hover:bg-surface">
            <Link2 size={18} aria-hidden="true" /> Copy link
          </button>
          {isOwn ? (
            <button role="menuitem" type="button" onClick={remove} className="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold text-danger hover:bg-danger-soft">
              <Trash2 size={18} aria-hidden="true" /> Delete post
            </button>
          ) : null}
          {canModerate ? (
            <button role="menuitem" type="button" onClick={moderate} className="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold text-danger hover:bg-danger-soft">
              <ShieldX size={18} aria-hidden="true" /> Remove from community
            </button>
          ) : null}
          {!isOwn && !reporting ? (
            <button role="menuitem" type="button" onClick={() => setReporting(true)} className="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold hover:bg-surface">
              <Flag size={18} aria-hidden="true" /> Report post
            </button>
          ) : null}
          {reporting ? (
            <div className="border-t border-line pt-1">
              <p className="px-4 pb-1 pt-2 text-[0.8125rem] font-semibold text-ink-3">What is wrong with it?</p>
              {REPORT_REASONS.map((reason) => (
                <button key={reason.id} role="menuitem" type="button" onClick={() => report(reason.id)} className="block w-full px-4 py-2.5 text-left hover:bg-surface">
                  {reason.label}
                </button>
              ))}
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  );

  const views = post.views_count ?? 0;
  const body = post.body ?? "";
  const long = !focused && (body.length > LONG_CHARS || body.split("\n").length > LONG_LINES);

  const likeAction = (
    <Action
      icon={Heart}
      tone="like"
      active={liked}
      value={likes}
      label={liked ? "Unlike" : "Like"}
      onClick={toggleLike}
      iconClass={justLiked ? "like-pop" : undefined}
      onIconAnimationEnd={() => setJustLiked(false)}
    />
  );

  // The same row X uses: reply, repost, like and views spread across the
  // width, with save and share together at the end.
  const actions = (
    <footer className={cx("flex items-center justify-between gap-1", focused ? "px-1 py-1" : "mt-0.5")}>
      <div className={cx("grid flex-1", focused ? "max-w-[340px] grid-cols-3" : "max-w-[440px] grid-cols-4")}>
        <span className="flex">
          <Action icon={MessageCircle} tone="link" value={post.replies_count} label={`${post.replies_count} replies. Reply`} href={href} />
        </span>
        <span className="flex">
          <Action icon={Repeat2} tone="repost" active={reposted} value={reposts} label={reposted ? "Undo repost" : "Repost"} onClick={toggleRepost} />
        </span>
        <span className="flex">{likeAction}</span>
        {!focused ? (
          <span className="-ml-2 flex items-center text-ink-3" title={`${views} ${views === 1 ? "view" : "views"}`}>
            <span className="flex size-[34px] items-center justify-center">
              <ChartNoAxesColumn size={18} strokeWidth={1.9} aria-hidden="true" />
            </span>
            <span className="min-w-[2ch] pl-0.5 text-[0.8125rem] tabular-nums">
              {views ? count(views) : ""}
              <span className="sr-only"> {views === 1 ? "view" : "views"}</span>
            </span>
          </span>
        ) : null}
      </div>
      <div className="-mr-2 flex shrink-0 items-center">
        <span className="ml-2 flex">
          <Action icon={Bookmark} tone="link" active={saved} solid label={saved ? "Remove bookmark" : "Bookmark"} onClick={toggleSaved} />
        </span>
        <span className="ml-2 flex">
          <Action icon={Share} tone="link" label="Copy link to post" onClick={copyLink} />
        </span>
      </div>
    </footer>
  );

  const status = notice ? (
    <p role="status" className="pb-2 text-[0.8125rem] text-ink-2">
      {notice}
    </p>
  ) : null;

  if (focused) {
    return (
      <article ref={cardRef} className="px-4 pt-3">
        <div className="flex items-center gap-3">
          <Link href={`/u/${post.author.username}`} aria-label={`${post.author.name}'s profile`}>
            <Avatar user={post.author} size={44} />
          </Link>
          <div className="flex min-w-0 flex-1 flex-col leading-tight">{authorLine}</div>
          {menu}
        </div>

        <p className="mt-3 whitespace-pre-wrap break-words text-[1.0625rem] leading-[1.45] text-ink">
          <RichText text={body} />
        </p>

        <PostMedia media={post.media} />
        {post.event ? <EventCard event={post.event} /> : null}

        <p className="mt-3.5 border-b border-line pb-3.5 text-ink-3">
          <time dateTime={post.created_at} suppressHydrationWarning>
            {fullDate(post.created_at)}
          </time>
          {views > 0 ? (
            <>
              <span aria-hidden="true"> · </span>
              <span className="font-bold text-ink">{count(views)}</span> {views === 1 ? "View" : "Views"}
            </>
          ) : null}
        </p>

        <div className="border-b border-line">{actions}</div>
        {status}
      </article>
    );
  }

  return (
    <article
      ref={cardRef}
      onClick={openThread}
      className={cx(
        "relative cursor-pointer px-4 pt-3 transition-colors duration-150 hover:bg-ink/[0.025]",
        !connected && "border-b border-line",
        fresh && "arrive",
      )}
    >
      {pinned ? (
        <p className="mb-1 flex items-center gap-2 pl-6 text-[0.8125rem] font-bold text-ink-3">
          <Pin size={14} strokeWidth={2.2} aria-hidden="true" /> Pinned
        </p>
      ) : null}
      {repostedBy ? (
        <p className="mb-1 flex items-center gap-2 pl-6 text-[0.8125rem] font-bold text-ink-3">
          <Repeat2 size={15} strokeWidth={2.2} aria-hidden="true" />
          <Link href={`/u/${repostedBy.username}`} className="hover:underline">
            {repostedBy.id === viewer.id ? "You" : repostedBy.name} reposted
          </Link>
          <AccountMark user={repostedBy} />
        </p>
      ) : null}

      <div className="flex gap-3">
        <div className="flex flex-col items-center">
          <Link href={`/u/${post.author.username}`} aria-label={`${post.author.name}'s profile`}>
            <Avatar user={post.author} size={40} />
          </Link>
          {connected ? <span className="mt-1 w-0.5 grow rounded bg-line" aria-hidden="true" /> : null}
        </div>

        <div className="min-w-0 flex-1 pb-1.5">
          <header className="flex items-start gap-2">
            <div className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-1.5">{authorLine}</div>
            {menu}
          </header>

          {post.reply_to_id ? (
            <p className="text-ink-3">
              Replying to{" "}
              {post.reply_to_username ? (
                <Link href={`/u/${post.reply_to_username}`} className="text-link hover:underline">
                  @{post.reply_to_username}
                </Link>
              ) : (
                "a deleted post"
              )}
            </p>
          ) : null}

          <p className="whitespace-pre-wrap break-words text-ink">
            <RichText text={long && !expanded ? opening(body) : body} />
          </p>
          {long && !expanded ? (
            <button type="button" onClick={() => setExpanded(true)} aria-label="Show the rest of this post" className="text-link hover:underline">
              Show more
            </button>
          ) : null}

          <PostMedia media={post.media} />
          {post.event && !hideEvent ? <EventCard event={post.event} compact /> : null}

          {actions}
          {status}
        </div>
      </div>
    </article>
  );
}
