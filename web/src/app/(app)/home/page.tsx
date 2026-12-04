import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { api, getMe } from "@/lib/api";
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
  // Fetch the account and the first page of the feed together.
  const [me, feed] = await Promise.all([
    getMe(),
    api<Page<Post>>("/feed?tab=for-you"),
  ]);

  if (!me.onboarded) {
    redirect("/welcome");
  }

  return <HomeFeed me={me} initialFeed={feed} />;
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
