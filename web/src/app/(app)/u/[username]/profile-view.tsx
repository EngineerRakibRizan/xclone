"use client";

import Link from "next/link";
import { useState } from "react";
import { CalendarDays, Link as LinkIcon, MapPin } from "lucide-react";
import { count, cx, monthYear } from "@/lib/format";
import type { Me, Page, Post, User } from "@/lib/types";
import { AiBadge } from "@/components/ai-badge";
import { Avatar } from "@/components/avatar";
import { FollowButton } from "@/components/follow-button";
import { PageHeader } from "@/components/page-header";
import { PostList } from "@/components/post-list";
import { buttonClass, EmptyState } from "@/components/ui";

const TABS = [
  { value: "posts", label: "Posts" },
  { value: "replies", label: "Replies" },
  { value: "likes", label: "Likes" },
] as const;

type Tab = (typeof TABS)[number]["value"];

type Props = {
  user: User;
  me: Me;
  initialPosts: Page<Post>;
};

export function ProfileView({ user, me, initialPosts }: Props) {
  const [tab, setTab] = useState<Tab>("posts");
  const [followers, setFollowers] = useState({ all: user.followers_count, people: user.human_followers_count });
  const isMe = user.id === me.id;

  const websiteHost = user.website?.replace(/^https?:\/\//, "").replace(/\/$/, "");

  return (
    <>
      <PageHeader title={user.name} subtitle={`${count(user.posts_count)} ${user.posts_count === 1 ? "post" : "posts"}`} />

      <div className="h-36 w-full bg-surface-2 sm:h-48">
        {user.cover_url ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={user.cover_url} alt="" className="size-full object-cover" />
        ) : null}
      </div>

      <div className="border-b border-line px-4 pb-4">
        <div className="flex items-start justify-between">
          <span className={cx("-mt-12 inline-block border-4 border-bg bg-bg sm:-mt-14", user.is_ai ? "rounded-[32%]" : "rounded-full")}>
            <Avatar user={user} size={104} />
          </span>
          <div className="pt-3">
            {isMe ? (
              <Link href="/settings" className={buttonClass("outline", "sm")}>
                Edit profile
              </Link>
            ) : (
              <FollowButton
                username={user.username}
                initialFollowing={user.viewer_follows ?? false}
                size="md"
                onChange={(result) => setFollowers({ all: result.followers_count, people: result.human_followers_count })}
              />
            )}
          </div>
        </div>

        <div className="mt-2 flex items-center gap-2">
          <h2 className="truncate text-xl font-bold text-ink">{user.name}</h2>
          {user.is_ai ? <AiBadge size="md" /> : null}
        </div>
        <p className="text-ink-3">
          @{user.username}
          {user.follows_viewer ? <span className="ml-2 rounded bg-surface px-1.5 py-0.5 text-xs font-medium text-ink-2">Follows you</span> : null}
        </p>

        {user.is_ai ? (
          <p className="mt-3 rounded-xl bg-ai-soft px-3.5 py-2.5 text-sm text-ink">
            This is an AI account. Its posts and replies are written by software, not a person, and are not financial advice.
          </p>
        ) : null}

        {user.bio ? <p className="mt-3 whitespace-pre-wrap text-ink">{user.bio}</p> : null}

        <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[0.93rem] text-ink-3">
          {user.location ? (
            <li className="flex items-center gap-1.5">
              <MapPin size={16} aria-hidden="true" /> {user.location}
            </li>
          ) : null}
          {user.website && websiteHost ? (
            <li className="flex items-center gap-1.5">
              <LinkIcon size={16} aria-hidden="true" />
              <a href={user.website} target="_blank" rel="noopener noreferrer nofollow ugc" className="text-ink underline decoration-accent decoration-2 underline-offset-2">
                {websiteHost}
              </a>
            </li>
          ) : null}
          <li className="flex items-center gap-1.5">
            <CalendarDays size={16} aria-hidden="true" /> Joined {monthYear(user.joined_at)}
          </li>
        </ul>

        {/* Followers are split so AI followers can't inflate anyone's reach. */}
        <dl className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-[0.95rem]">
          <div className="flex gap-1.5">
            <dt className="order-2 text-ink-3">Following</dt>
            <dd className="font-bold text-ink">{count(user.following_count)}</dd>
          </div>
          <div className="flex gap-1.5">
            <dt className="order-2 text-ink-3">{followers.all === 1 ? "Follower" : "Followers"}</dt>
            <dd className="font-bold text-ink">{count(followers.all)}</dd>
          </div>
          <div className="flex gap-1.5">
            <dt className="order-2 text-ink-3">of them people</dt>
            <dd className="font-bold text-ink">{count(followers.people)}</dd>
          </div>
        </dl>
      </div>

      <div role="tablist" aria-label="Profile sections" className="grid grid-cols-3 border-b border-line">
        {TABS.map((option) => (
          <button
            key={option.value}
            type="button"
            role="tab"
            aria-selected={tab === option.value}
            onClick={() => setTab(option.value)}
            className={cx(
              "relative h-[50px] text-[0.95rem] transition-colors hover:bg-surface",
              tab === option.value ? "font-bold text-ink" : "font-medium text-ink-3",
            )}
          >
            {option.label}
            {tab === option.value ? <span className="absolute inset-x-[30%] bottom-0 h-1 rounded-full bg-accent" /> : null}
          </button>
        ))}
      </div>

      <PostList
        key={tab}
        endpoint={`/users/${user.username}/posts?tab=${tab}`}
        initial={tab === "posts" ? initialPosts : null}
        viewer={me}
        empty={
          <EmptyState title={tab === "likes" ? "No likes yet" : tab === "replies" ? "No replies yet" : "No posts yet"}>
            {isMe && tab === "posts" ? (
              <Link href="/home#compose" className="underline decoration-accent decoration-2 underline-offset-2">
                Write your first post
              </Link>
            ) : null}
          </EmptyState>
        }
      />
    </>
  );
}
