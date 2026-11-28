import type { Metadata } from "next";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { api, getMe } from "@/lib/api";
import { PEOPLE_ONLY_COOKIE } from "@/lib/config";
import type { Page, Post } from "@/lib/types";
import { PostSkeletons } from "@/components/skeletons";
import { HomeFeed } from "./home-feed";

export const metadata: Metadata = { title: "Home" };

export default function HomePage() {
  return (
    <Suspense fallback={<HomeSkeleton />}>
      <Home />
    </Suspense>
  );
}

async function Home() {
  const peopleOnly = (await cookies()).get(PEOPLE_ONLY_COOKIE)?.value === "1";

  // Fetch the account and the first page of the feed together.
  const [me, feed] = await Promise.all([
    getMe(),
    api<Page<Post>>(`/feed?tab=for-you${peopleOnly ? "&people_only=1" : ""}`),
  ]);

  if (!me.onboarded) {
    redirect("/welcome");
  }

  return <HomeFeed me={me} initialFeed={feed} initialPeopleOnly={peopleOnly} />;
}

function HomeSkeleton() {
  return (
    <div>
      <div className="h-[104px] border-b border-line" />
      <div className="h-[120px] border-b border-line" />
      <PostSkeletons />
    </div>
  );
}
