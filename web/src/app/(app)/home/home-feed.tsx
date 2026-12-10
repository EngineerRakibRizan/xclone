"use client";

import { useRef, useState } from "react";
import { cx } from "@/lib/format";
import type { FeedTab, Me, Page, Post } from "@/lib/types";
import { Composer } from "@/components/composer";
import { PostCard } from "@/components/post-card";
import { PostList, type PostListHandle } from "@/components/post-list";
import { EmptyState } from "@/components/ui";

const TABS: Array<{ value: FeedTab; label: string }> = [
  { value: "for-you", label: "For you" },
  { value: "following", label: "Following" },
];

type Props = {
  me: Me;
  initialFeed: Page<Post>;
};

export function HomeFeed({ me, initialFeed }: Props) {
  const [tab, setTab] = useState<FeedTab>("for-you");
  // The business's announcement, kept above everything else.
  const [pinned, setPinned] = useState(initialFeed.pinned ?? null);
  const list = useRef<PostListHandle>(null);

  const endpoint = `/feed?tab=${tab}`;
  const isInitialView = tab === "for-you";

  return (
    <>
      <div className="sticky top-0 z-20 border-b border-line bg-bg/85 backdrop-blur-xl">
        <h1 className="sr-only">Home</h1>

        <div role="tablist" aria-label="Feed" className="grid grid-cols-2">
          {TABS.map((option) => (
            <button
              key={option.value}
              type="button"
              role="tab"
              aria-selected={tab === option.value}
              onClick={() => setTab(option.value)}
              className="group flex h-[53px] justify-center transition-colors duration-150 hover:bg-ink/[0.06]"
            >
              <span className={cx("relative flex h-full items-center", tab === option.value ? "font-bold text-ink" : "font-medium text-ink-3")}>
                {option.label}
                {tab === option.value ? <span className="absolute inset-x-0 bottom-0 h-1 rounded-full bg-accent" /> : null}
              </span>
            </button>
          ))}
        </div>

      </div>

      <Composer me={me} onPosted={(post) => list.current?.add(post)} />

      {isInitialView && pinned ? <PostCard post={pinned} viewer={me} pinned onDeleted={() => setPinned(null)} /> : null}

      <PostList
        key={endpoint}
        ref={list}
        endpoint={endpoint}
        initial={isInitialView ? initialFeed : null}
        viewer={me}
        live
        empty={
          tab === "following" ? (
            <EmptyState title="Your Following feed is empty">Follow a few accounts and their posts will show up here.</EmptyState>
          ) : (
            <EmptyState title="No posts yet">Write the first one above.</EmptyState>
          )
        }
      />
    </>
  );
}
