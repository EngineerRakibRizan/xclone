"use client";

import { useCallback, useEffect, useImperativeHandle, useRef, useState, type ReactNode, type Ref } from "react";
import { ArrowUp } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { plural } from "@/lib/format";
import type { Page, Post, User } from "@/lib/types";
import { Avatar } from "./avatar";
import { PostCard } from "./post-card";
import { PostSkeletons } from "./skeletons";
import { Button } from "./ui";

export type PostListHandle = {
  /** Put a new post at the top (or bottom) without refetching. */
  add: (post: Post, position?: "top" | "bottom") => void;
};

type Props = {
  /** API path that returns a cursor-paginated list of posts. */
  endpoint: string;
  /** First page rendered on the server. Omit to fetch on mount. */
  initial?: Page<Post> | null;
  viewer: Pick<User, "id"> & { role?: string };
  empty: ReactNode;
  /**
   * Check for newer posts every few seconds and offer them in a "Show posts"
   * pill. The endpoint must accept `after_id`.
   */
  live?: boolean;
  /** Leave the headline card off each post: the page is about that story already. */
  hideEvent?: boolean;
  ref?: Ref<PostListHandle>;
};

const POLL_MS = 6_000;

function fetchPage(endpoint: string, cursor: string | null): Promise<Page<Post>> {
  const separator = endpoint.includes("?") ? "&" : "?";
  return x<Page<Post>>(cursor ? `${endpoint}${separator}cursor=${encodeURIComponent(cursor)}` : endpoint);
}

const messageFor = (error: unknown) => (error instanceof RequestError ? error.message : "Couldn't load posts.");

export function PostList({ endpoint, initial = null, viewer, empty, live = false, hideEvent = false, ref }: Props) {
  const [posts, setPosts] = useState<Post[]>(initial?.data ?? []);
  const [cursor, setCursor] = useState<string | null>(initial?.meta.next_cursor ?? null);
  const [loaded, setLoaded] = useState(initial !== null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  /** Newer posts fetched in the background, waiting for the reader to ask. */
  const [waiting, setWaiting] = useState<Post[]>([]);
  /** Ids to fade in because they arrived while the page was open. */
  const [fresh, setFresh] = useState<ReadonlySet<number>>(new Set());
  const sentinel = useRef<HTMLDivElement>(null);
  const busy = useRef(false);

  useImperativeHandle(ref, () => ({
    add: (post, position = "top") => {
      setPosts((current) => {
        if (current.some((item) => item.id === post.id)) return current;
        return position === "top" ? [post, ...current] : [...current, post];
      });
      setFresh((current) => new Set(current).add(post.id));
    },
  }));

  const append = useCallback((page: Page<Post>) => {
    setPosts((current) => {
      const seen = new Set(current.map((post) => post.id));
      return [...current, ...page.data.filter((post) => !seen.has(post.id))];
    });
    setCursor(page.meta.next_cursor);
    setLoaded(true);
    setError(null);
  }, []);

  // No server-rendered first page: fetch it once on mount.
  const needsFirstPage = initial === null;
  useEffect(() => {
    if (!needsFirstPage) return;

    let cancelled = false;
    fetchPage(endpoint, null).then(
      (page) => !cancelled && append(page),
      (caught) => !cancelled && setError(messageFor(caught)),
    );
    return () => {
      cancelled = true;
    };
  }, [needsFirstPage, endpoint, append]);

  const loadMore = useCallback(async () => {
    if (busy.current) return;
    busy.current = true;
    setLoadingMore(true);
    setError(null);

    try {
      append(await fetchPage(endpoint, loaded ? cursor : null));
    } catch (caught) {
      setError(messageFor(caught));
    } finally {
      busy.current = false;
      setLoadingMore(false);
    }
  }, [endpoint, cursor, loaded, append]);

  // Load the next page shortly before the reader reaches the end.
  useEffect(() => {
    const element = sentinel.current;
    if (!element || !cursor || error) return;

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries[0]?.isIntersecting) loadMore();
      },
      { rootMargin: "600px" },
    );
    observer.observe(element);
    return () => observer.disconnect();
  }, [cursor, error, loadMore]);

  // Live mode: look for newer posts while the tab is visible.
  const newestId = Math.max(0, ...posts.map((post) => post.id), ...waiting.map((post) => post.id));
  useEffect(() => {
    if (!live || !loaded) return;

    const check = () => {
      if (document.visibilityState !== "visible") return;
      const separator = endpoint.includes("?") ? "&" : "?";
      x<{ data: Post[] }>(`${endpoint}${separator}after_id=${newestId}`).then(
        ({ data }) => {
          if (data.length === 0) return;
          setWaiting((current) => {
            const seen = new Set(current.map((post) => post.id));
            return [...data.filter((post) => !seen.has(post.id)), ...current];
          });
        },
        () => undefined, // A missed check is fine; the next one will catch up.
      );
    };

    const timer = setInterval(check, POLL_MS);
    document.addEventListener("visibilitychange", check);
    return () => {
      clearInterval(timer);
      document.removeEventListener("visibilitychange", check);
    };
  }, [live, loaded, endpoint, newestId]);

  // Posts the reader already has (their own new post, say) don't count as waiting.
  const known = new Set(posts.map((post) => post.id));
  const unseen = waiting.filter((post) => !known.has(post.id));

  function showWaiting() {
    setPosts((current) => {
      const seen = new Set(current.map((post) => post.id));
      return [...unseen.filter((post) => !seen.has(post.id)), ...current];
    });
    setFresh(new Set(unseen.map((post) => post.id)));
    setWaiting([]);
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  const remove = useCallback((id: number) => {
    setPosts((current) => current.filter((post) => post.id !== id && post.repost_of?.id !== id));
  }, []);

  // When several accounts repost the same post, show it once: the first
  // (newest) appearance wins and later ones are skipped.
  const shown = new Set<number>();
  const visible = posts.filter((post) => {
    const original = post.repost_of?.id ?? post.id;
    if (shown.has(original)) return false;
    shown.add(original);
    return true;
  });

  if (!loaded && !error) {
    return <PostSkeletons />;
  }

  return (
    <div>
      {unseen.length > 0 ? (
        <div className="pointer-events-none sticky top-[116px] z-10 flex h-0 justify-center">
          <button
            type="button"
            onClick={showWaiting}
            className="arrive pointer-events-auto mt-3 flex h-9 items-center gap-2 rounded-full bg-link pl-2 pr-4 text-[0.875rem] font-bold text-white shadow-pop transition-transform hover:scale-[1.03]"
          >
            <span className="flex -space-x-2">
              {unseen
                .filter((post, index, all) => all.findIndex((other) => other.author.id === post.author.id) === index)
                .slice(0, 3)
                .map((post) => (
                  <Avatar key={post.author.id} user={post.author} size={24} className="ring-2 ring-link" />
                ))}
            </span>
            <ArrowUp size={15} strokeWidth={2.6} aria-hidden="true" />
            Show {plural(unseen.length, "post")}
          </button>
        </div>
      ) : null}

      {visible.map((post) => (
        <PostCard key={post.id} post={post} viewer={viewer} fresh={fresh.has(post.id)} onDeleted={remove} hideEvent={hideEvent} />
      ))}

      {loaded && visible.length === 0 && !error ? empty : null}

      {error ? (
        <div className="px-6 py-8 text-center">
          <p className="text-ink-2">{error}</p>
          <Button variant="outline" size="sm" className="mt-3" onClick={loadMore}>
            Try again
          </Button>
        </div>
      ) : null}

      {loadingMore ? <PostSkeletons count={2} /> : null}
      <div ref={sentinel} aria-hidden="true" className="h-px" />
    </div>
  );
}
