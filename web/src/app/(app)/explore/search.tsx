"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { Search as SearchIcon, X } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import type { Post, User } from "@/lib/types";
import { PostCard } from "@/components/post-card";
import { PostSkeletons } from "@/components/skeletons";
import { EmptyState } from "@/components/ui";
import { UserRow } from "@/components/user-row";

type Outcome = { term: string; users: User[]; posts: Post[]; error?: string };

type Props = {
  viewerId: number;
  /** Shown when the search box is empty: trends and suggestions. */
  children: ReactNode;
};

/**
 * Remounts the search box whenever the ?q= in the address changes, so links
 * like /explore?q=%23gold work while the page is already open.
 */
export function Search(props: Props) {
  const linked = useSearchParams().get("q") ?? "";
  return <SearchBox key={linked} linked={linked} {...props} />;
}

function SearchBox({ viewerId, children, linked }: Props & { linked: string }) {
  const router = useRouter();
  const [query, setQuery] = useState(linked);
  const [outcome, setOutcome] = useState<Outcome | null>(null);

  const term = query.trim();
  const active = term.length >= 2;
  // Results for an older search are ignored rather than shown under a new one.
  const current = active && outcome?.term === term ? outcome : null;

  // Search as the person types, after a short pause.
  useEffect(() => {
    if (!active) return;

    const controller = new AbortController();
    const timer = setTimeout(() => {
      x<{ users: User[]; posts: Post[] }>(`/search?q=${encodeURIComponent(term)}`, { signal: controller.signal }).then(
        (results) => setOutcome({ term, ...results }),
        (caught) => {
          if (caught instanceof DOMException && caught.name === "AbortError") return;
          setOutcome({
            term,
            users: [],
            posts: [],
            error: caught instanceof RequestError ? caught.message : "Search isn't working right now. Try again.",
          });
        },
      );
    }, 250);

    return () => {
      controller.abort();
      clearTimeout(timer);
    };
  }, [term, active]);

  function clear() {
    setQuery("");
    if (linked) router.replace("/explore");
  }

  function removePost(id: number) {
    setOutcome((value) => value && { ...value, posts: value.posts.filter((post) => post.id !== id) });
  }

  return (
    <>
      <div className="border-b border-line p-3">
        <div className="flex h-11 items-center gap-2.5 rounded-full bg-surface px-4 focus-within:outline focus-within:outline-2 focus-within:outline-ink">
          <SearchIcon size={18} className="shrink-0 text-ink-3" aria-hidden="true" />
          <input
            type="search"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder="Search posts and accounts"
            aria-label="Search posts and accounts"
            className="h-full w-full bg-transparent text-ink placeholder:text-ink-3 focus:outline-none [&::-webkit-search-cancel-button]:hidden"
          />
          {query ? (
            <button type="button" onClick={clear} aria-label="Clear search" className="flex size-7 shrink-0 items-center justify-center rounded-full hover:bg-surface-2">
              <X size={16} />
            </button>
          ) : null}
        </div>
      </div>

      {!active ? (
        children
      ) : current === null ? (
        <PostSkeletons count={4} />
      ) : current.error ? (
        <EmptyState title="Search failed">{current.error}</EmptyState>
      ) : current.users.length === 0 && current.posts.length === 0 ? (
        <EmptyState title={`No results for “${term}”`}>Check the spelling, or try a shorter search.</EmptyState>
      ) : (
        <div aria-live="polite">
          {current.users.length > 0 ? (
            <section aria-label="Accounts" className="border-b border-line">
              <h2 className="px-4 pb-1 pt-4 text-lg font-bold">Accounts</h2>
              {current.users.map((user) => (
                <UserRow key={user.id} user={user} viewerId={viewerId} showBio />
              ))}
            </section>
          ) : null}
          {current.posts.length > 0 ? (
            <section aria-label="Posts">
              <h2 className="px-4 pb-2 pt-4 text-lg font-bold">Posts</h2>
              {current.posts.map((post) => (
                <PostCard key={post.id} post={post} viewer={{ id: viewerId }} onDeleted={removePost} />
              ))}
            </section>
          ) : null}
        </div>
      )}
    </>
  );
}
