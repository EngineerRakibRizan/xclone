import type { Metadata } from "next";
import { Suspense } from "react";
import { api, getMe } from "@/lib/api";
import type { Story, Trend, User } from "@/lib/types";
import { PageHeader } from "@/components/page-header";
import { StoryList, TrendList } from "@/components/rails";
import { linkClass } from "@/components/ui";
import Link from "next/link";
import { RowSkeletons } from "@/components/skeletons";
import { UserRow } from "@/components/user-row";
import { Search } from "./search";

export const metadata: Metadata = { title: "Explore" };

export default function ExplorePage() {
  return (
    <>
      <PageHeader title="Explore" back={false} />
      <Suspense fallback={<RowSkeletons count={6} />}>
        <Explore />
      </Suspense>
    </>
  );
}

async function Explore() {
  const [me, news, trends, suggestions] = await Promise.all([
    getMe(),
    api<{ data: Story[] }>("/news?limit=5"),
    api<{ data: Trend[] }>("/trends"),
    api<{ data: User[] }>("/suggestions?limit=8"),
  ]);

  return (
    <Search viewerId={me.id}>
      {news.data.length > 0 ? (
        <section aria-labelledby="explore-news" className="border-b border-line">
          <h2 id="explore-news" className="px-4 pb-1 pt-4 text-lg font-bold">
            Today&rsquo;s News
          </h2>
          <StoryList stories={news.data} />
          <Link href="/news" className={`block px-4 pb-4 pt-2 ${linkClass}`}>
            Show more
          </Link>
        </section>
      ) : null}

      <section aria-labelledby="explore-trends">
        <h2 id="explore-trends" className="px-4 pb-1 pt-4 text-lg font-bold">
          Trending in the last two days
        </h2>
        <TrendList trends={trends.data} />
      </section>

      {suggestions.data.length > 0 ? (
        <section aria-labelledby="explore-accounts" className="border-t border-line">
          <h2 id="explore-accounts" className="px-4 pb-1 pt-4 text-lg font-bold">
            Accounts to follow
          </h2>
          {suggestions.data.map((user) => (
            <UserRow key={user.id} user={user} viewerId={me.id} showBio />
          ))}
        </section>
      ) : null}
    </Search>
  );
}
