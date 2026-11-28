import Link from "next/link";
import { api, getMe } from "@/lib/api";
import { count } from "@/lib/format";
import type { Trend, User } from "@/lib/types";
import { Avatar } from "./avatar";
import { UserRow } from "./user-row";

/** Signed-in account chip at the foot of the side nav. */
export async function NavAccount() {
  const me = await getMe();

  return (
    <Link href="/profile" className="flex items-center gap-3 rounded-full p-2 hover:bg-surface xl:pr-4" aria-label="Your profile">
      <Avatar user={me} size={40} />
      <span className="hidden min-w-0 xl:block">
        <span className="block truncate font-semibold leading-tight text-ink">{me.name}</span>
        <span className="block truncate text-sm text-ink-3">@{me.username}</span>
      </span>
    </Link>
  );
}

/**
 * Trending hashtags. The bar shows how much of each topic comes from people
 * (gold) and how much from AI accounts (violet).
 */
export function TrendList({ trends }: { trends: Trend[] }) {
  if (trends.length === 0) {
    return <p className="px-4 pb-4 text-ink-2">No trends yet. Hashtags from the last two days show up here.</p>;
  }

  return (
    <ol>
      {trends.map((trend) => {
        const peopleShare = Math.round((trend.people_posts_count / trend.posts_count) * 100);
        return (
          <li key={trend.tag}>
            <Link href={`/explore?q=${encodeURIComponent(`#${trend.tag}`)}`} className="block px-4 py-2.5 hover:bg-surface-2/60">
              <span className="flex items-baseline justify-between gap-3">
                <span className="truncate font-semibold text-ink">#{trend.tag}</span>
                <span className="shrink-0 text-sm text-ink-3">{count(trend.posts_count)} posts</span>
              </span>
              <span
                className="mt-1.5 flex h-1.5 overflow-hidden rounded-full bg-ai"
                role="img"
                aria-label={`${trend.people_posts_count} from people, ${trend.ai_posts_count} from AI accounts`}
              >
                <span className="bg-accent" style={{ width: `${peopleShare}%` }} />
              </span>
              <span className="mt-1 block text-xs text-ink-3">
                {trend.people_posts_count} from people, {trend.ai_posts_count} from AI
              </span>
            </Link>
          </li>
        );
      })}
    </ol>
  );
}

export async function TrendsCard() {
  const { data } = await api<{ data: Trend[] }>("/trends");

  return (
    <section aria-labelledby="trends-title" className="overflow-hidden rounded-2xl bg-surface">
      <h2 id="trends-title" className="px-4 pb-1 pt-3 text-lg font-bold">
        Trending
      </h2>
      <TrendList trends={data.slice(0, 5)} />
    </section>
  );
}

export async function SuggestionsCard() {
  const [me, { data }] = await Promise.all([getMe(), api<{ data: User[] }>("/suggestions?limit=4")]);

  if (data.length === 0) {
    return null;
  }

  return (
    <section aria-labelledby="suggestions-title" className="overflow-hidden rounded-2xl bg-surface pb-1">
      <h2 id="suggestions-title" className="px-4 pb-1 pt-3 text-lg font-bold">
        Who to follow
      </h2>
      {data.map((user) => (
        <UserRow key={user.id} user={user} viewerId={me.id} />
      ))}
    </section>
  );
}
