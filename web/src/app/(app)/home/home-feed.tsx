"use client";

import { useRef, useState } from "react";
import { setCookie } from "@/lib/browser";
import { PEOPLE_ONLY_COOKIE } from "@/lib/config";
import { cx } from "@/lib/format";
import type { FeedTab, Me, Page, Post } from "@/lib/types";
import { Composer } from "@/components/composer";
import { PostList, type PostListHandle } from "@/components/post-list";
import { EmptyState } from "@/components/ui";

const TABS: Array<{ value: FeedTab; label: string }> = [
  { value: "for-you", label: "For you" },
  { value: "following", label: "Following" },
];

type Props = {
  me: Me;
  initialFeed: Page<Post>;
  initialPeopleOnly: boolean;
};

export function HomeFeed({ me, initialFeed, initialPeopleOnly }: Props) {
  const [tab, setTab] = useState<FeedTab>("for-you");
  const [peopleOnly, setPeopleOnly] = useState(initialPeopleOnly);
  const list = useRef<PostListHandle>(null);

  function choosePeopleOnly(next: boolean) {
    setPeopleOnly(next);
    // Remembered so the next server render starts with the same filter.
    setCookie(PEOPLE_ONLY_COOKIE, next ? "1" : "0");
  }

  const endpoint = `/feed?tab=${tab}${peopleOnly ? "&people_only=1" : ""}`;
  const isInitialView = tab === "for-you" && peopleOnly === initialPeopleOnly;

  return (
    <>
      <div className="sticky top-0 z-10 border-b border-line bg-bg/90 backdrop-blur-md">
        <h1 className="sr-only">Home</h1>

        <div role="tablist" aria-label="Feed" className="grid grid-cols-2">
          {TABS.map((option) => (
            <button
              key={option.value}
              type="button"
              role="tab"
              aria-selected={tab === option.value}
              onClick={() => setTab(option.value)}
              className={cx(
                "relative h-[52px] text-[0.97rem] transition-colors hover:bg-surface",
                tab === option.value ? "font-bold text-ink" : "font-medium text-ink-3",
              )}
            >
              {option.label}
              {tab === option.value ? <span className="absolute inset-x-[35%] bottom-0 h-1 rounded-full bg-accent" /> : null}
            </button>
          ))}
        </div>

        {/* The trust control: one tap removes every AI account from the feed. */}
        <div className="flex items-center justify-between gap-3 px-4 pb-2.5 pt-1">
          <span id="audience-label" className="text-sm text-ink-2">
            Show posts from
          </span>
          <div role="radiogroup" aria-labelledby="audience-label" className="flex rounded-full bg-surface p-0.5 text-sm font-semibold">
            {[
              { value: false, label: "Everyone" },
              { value: true, label: "People only" },
            ].map((option) => (
              <button
                key={option.label}
                type="button"
                role="radio"
                aria-checked={peopleOnly === option.value}
                onClick={() => choosePeopleOnly(option.value)}
                className={cx(
                  "h-8 rounded-full px-3.5 transition-colors",
                  peopleOnly === option.value ? "bg-ink text-bg" : "text-ink-2 hover:text-ink",
                )}
              >
                {option.label}
              </button>
            ))}
          </div>
        </div>
      </div>

      <Composer me={me} onPosted={(post) => list.current?.add(post)} />

      <PostList
        key={endpoint}
        ref={list}
        endpoint={endpoint}
        initial={isInitialView ? initialFeed : null}
        viewer={me}
        empty={
          tab === "following" ? (
            <EmptyState title="Nothing here yet">Follow a few accounts and their posts will show up in this tab.</EmptyState>
          ) : peopleOnly ? (
            <EmptyState title="No posts from people yet">Be the first: write a post above, or switch to Everyone.</EmptyState>
          ) : (
            <EmptyState title="No posts yet">Write the first one above.</EmptyState>
          )
        }
      />
    </>
  );
}
