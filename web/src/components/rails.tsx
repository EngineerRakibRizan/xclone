import Link from "next/link";
import { MoreHorizontal, ShieldCheck, Headset } from "lucide-react";
import { UnreadBadge } from "./unread-badge";
import { api, getMe } from "@/lib/api";
import { count, timeAgoLong } from "@/lib/format";
import type { Story, Trend, User } from "@/lib/types";
import { Avatar } from "./avatar";
import { linkClass } from "./ui";
import { UserRow } from "./user-row";

/** Signed-in account chip at the foot of the side nav. */
export async function NavAccount() {
  const me = await getMe();

  return (
    <Link
      href="/settings"
      aria-label="Account settings"
      className="flex items-center gap-3 rounded-full p-3 transition-colors duration-150 hover:bg-ink/[0.07]"
    >
      <Avatar user={me} size={40} />
      <span className="hidden min-w-0 flex-1 leading-tight xl:block">
        <span className="block truncate font-bold text-ink">{me.name}</span>
        <span className="block truncate text-ink-3">@{me.username}</span>
      </span>
      <MoreHorizontal size={18} className="hidden shrink-0 text-ink xl:block" aria-hidden="true" />
    </Link>
  );
}

/** Shown in the side nav to this community's administrators only. */
export async function AdminNavLink() {
  const me = await getMe();

  if (me.role !== "network_admin") {
    return null;
  }

  return (
    <Link href="/admin" aria-label="Community admin" className="group flex py-1 xl:w-full">
      <span className="flex h-[50px] items-center gap-5 rounded-full px-3 text-[1.25rem] text-ink transition-colors duration-150 group-hover:bg-ink/[0.07] xl:pr-7">
        <ShieldCheck size={26} strokeWidth={1.75} aria-hidden="true" />
        <span className="hidden xl:inline">Admin</span>
      </span>
    </Link>
  );
}

/** Shown to this community's operators and administrators: the conversations members hold with managed profiles. */
export async function ConsoleNavLink() {
  const me = await getMe();

  if (me.role !== "operator" && me.role !== "network_admin") {
    return null;
  }

  return (
    <Link href="/console" aria-label="Operator console" className="group flex py-1 xl:w-full">
      <span className="flex h-[50px] items-center gap-5 rounded-full px-3 text-[1.25rem] text-ink transition-colors duration-150 group-hover:bg-ink/[0.07] xl:pr-7">
        <span className="relative flex">
          <Headset size={26} strokeWidth={1.75} aria-hidden="true" />
          <UnreadBadge path="/console/summary" field="waiting" label="conversations waiting for an operator" />
        </span>
        <span className="hidden xl:inline">Console</span>
      </span>
    </Link>
  );
}

/** Trending hashtags. */
export function TrendList({ trends }: { trends: Trend[] }) {
  if (trends.length === 0) {
    return <p className="px-4 pb-4 text-ink-3">Nothing is trending yet. Hashtags from the last two days show up here.</p>;
  }

  return (
    <ol>
      {trends.map((trend, index) => {
        return (
          <li key={trend.tag}>
            <Link
              href={`/explore?q=${encodeURIComponent(`#${trend.tag}`)}`}
              className="block px-4 py-2.5 transition-colors duration-150 hover:bg-ink/[0.03]"
            >
              <span className="block text-[0.8125rem] text-ink-3">{index + 1}. Trending</span>
              <span className="block font-bold text-ink">#{trend.tag}</span>
              <span className="mt-0.5 block text-[0.8125rem] text-ink-3">
                {count(trend.posts_count)} {trend.posts_count === 1 ? "post" : "posts"}
              </span>
            </Link>
          </li>
        );
      })}
    </ol>
  );
}

/** The faces of a few accounts talking about a story, overlapped. */
function Voices({ voices }: { voices: Story["voices"] }) {
  if (voices.length === 0) return null;

  return (
    <span className="mr-1.5 flex shrink-0" aria-hidden="true">
      {voices.map((voice, index) => (
        <Avatar key={voice.id} user={voice} size={18} className={index > 0 ? "-ml-1.5 ring-2 ring-bg" : "ring-2 ring-bg"} />
      ))}
    </span>
  );
}

/** Headlines people here are talking about, each with its age, topic and post count. */
export function StoryList({ stories }: { stories: Story[] }) {
  return (
    <ol>
      {stories.map((story) => (
        <li key={story.id}>
          <Link href={`/news/${story.id}`} className="block px-4 py-2.5 transition-colors duration-150 hover:bg-ink/[0.03]">
            <span className="block font-bold leading-snug text-ink">{story.title}</span>
            <span className="mt-1.5 flex items-start text-[0.8125rem] leading-[18px] text-ink-3">
              <Voices voices={story.voices} />
              <span className="min-w-0">
                <time dateTime={story.published_at} suppressHydrationWarning>
                  {timeAgoLong(story.published_at)}
                </time>
                {story.topic ? ` · ${story.topic}` : ""} · {count(story.posts_count)} {story.posts_count === 1 ? "post" : "posts"}
              </span>
            </span>
          </Link>
        </li>
      ))}
    </ol>
  );
}

const cardClass = "overflow-hidden rounded-2xl border border-line";
const cardTitleClass = "px-4 pb-1 pt-3 text-[1.25rem] font-extrabold tracking-[-0.01em]";

/** Today's News. Left out entirely until there is a story with posts about it. */
export async function NewsCard() {
  const { data } = await api<{ data: Story[] }>("/news?limit=3");

  if (data.length === 0) {
    return null;
  }

  return (
    <section aria-labelledby="news-title" className={cardClass}>
      <h2 id="news-title" className={cardTitleClass}>
        Today&rsquo;s News
      </h2>
      <StoryList stories={data} />
      <Link href="/news" className={`block px-4 py-3.5 transition-colors hover:bg-ink/[0.03] ${linkClass}`}>
        Show more
      </Link>
    </section>
  );
}

export async function TrendsCard() {
  const { data } = await api<{ data: Trend[] }>("/trends");

  return (
    <section aria-labelledby="trends-title" className={cardClass}>
      <h2 id="trends-title" className={cardTitleClass}>
        What&rsquo;s trending
      </h2>
      <TrendList trends={data.slice(0, 5)} />
      {data.length > 0 ? (
        <Link href="/explore" className={`block px-4 py-3.5 transition-colors hover:bg-ink/[0.03] ${linkClass}`}>
          Show more
        </Link>
      ) : null}
    </section>
  );
}

export async function SuggestionsCard() {
  const [me, { data }] = await Promise.all([getMe(), api<{ data: User[] }>("/suggestions?limit=3")]);

  if (data.length === 0) {
    return null;
  }

  return (
    <section aria-labelledby="suggestions-title" className={cardClass}>
      <h2 id="suggestions-title" className={cardTitleClass}>
        Who to follow
      </h2>
      {data.map((user) => (
        <UserRow key={user.id} user={user} viewerId={me.id} />
      ))}
      <Link href="/explore" className={`block px-4 py-3.5 transition-colors hover:bg-ink/[0.03] ${linkClass}`}>
        Show more
      </Link>
    </section>
  );
}
