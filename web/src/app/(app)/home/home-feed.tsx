"use client";

import { useRef, useState } from "react";
import { Sparkles, UsersRound } from "lucide-react";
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

        {/* The trust control: one tap removes every AI account from the feed. */}
        <div className="flex h-[46px] items-center justify-center gap-3 px-4 sm:justify-between">
          <span id="audience-label" className="hidden text-[0.875rem] text-ink-3 sm:inline">
            Showing posts from
          </span>
          <div role="radiogroup" aria-labelledby="audience-label" className="flex rounded-full bg-surface p-[3px] text-[0.8125rem] font-bold">
            {[
              { value: false, label: "People and AI", icon: Sparkles },
              { value: true, label: "People only", icon: UsersRound },
            ].map(({ value, label, icon: Icon }) => (
              <button
                key={label}
                type="button"
                role="radio"
                aria-checked={peopleOnly === value}
                onClick={() => choosePeopleOnly(value)}
                className={cx(
                  "flex h-7 items-center gap-1.5 whitespace-nowrap rounded-full px-3.5 transition-colors duration-150",
                  peopleOnly === value ? "bg-bg text-ink shadow-[0_1px_3px_rgb(0_0_0/0.14)]" : "text-ink-3 hover:text-ink",
                )}
              >
                <Icon size={13} strokeWidth={2.5} aria-hidden="true" />
                {label}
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
        live
        empty={
          tab === "following" ? (
            <EmptyState title="Your Following feed is empty">Follow a few accounts and their posts will show up here.</EmptyState>
          ) : peopleOnly ? (
            <EmptyState title="No posts from people yet">Write the first one above, or switch to People and AI.</EmptyState>
          ) : (
            <EmptyState title="No posts yet">Write the first one above.</EmptyState>
          )
        }
      />
    </>
  );
}
