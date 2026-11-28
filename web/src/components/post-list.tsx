"use client";

import { useCallback, useEffect, useImperativeHandle, useRef, useState, type ReactNode, type Ref } from "react";
import { x, RequestError } from "@/lib/client";
import type { Page, Post, User } from "@/lib/types";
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
  viewer: Pick<User, "id">;
  empty: ReactNode;
  ref?: Ref<PostListHandle>;
};

function fetchPage(endpoint: string, cursor: string | null): Promise<Page<Post>> {
  const separator = endpoint.includes("?") ? "&" : "?";
  return x<Page<Post>>(cursor ? `${endpoint}${separator}cursor=${encodeURIComponent(cursor)}` : endpoint);
}

const messageFor = (error: unknown) => (error instanceof RequestError ? error.message : "Couldn't load posts.");

export function PostList({ endpoint, initial = null, viewer, empty, ref }: Props) {
  const [posts, setPosts] = useState<Post[]>(initial?.data ?? []);
  const [cursor, setCursor] = useState<string | null>(initial?.meta.next_cursor ?? null);
  const [loaded, setLoaded] = useState(initial !== null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const sentinel = useRef<HTMLDivElement>(null);
  const busy = useRef(false);

  useImperativeHandle(ref, () => ({
    add: (post, position = "top") =>
      setPosts((current) => {
        if (current.some((item) => item.id === post.id)) return current;
        return position === "top" ? [post, ...current] : [...current, post];
      }),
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

  const remove = useCallback((id: number) => {
    setPosts((current) => current.filter((post) => post.id !== id && post.repost_of?.id !== id));
  }, []);

  if (!loaded && !error) {
    return <PostSkeletons />;
  }

  return (
    <div>
      {posts.map((post) => (
        <PostCard key={post.id} post={post} viewer={viewer} onDeleted={remove} />
      ))}

      {loaded && posts.length === 0 && !error ? empty : null}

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
