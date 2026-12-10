import type { Metadata } from "next";
import { Suspense } from "react";
import { api, getMe } from "@/lib/api";
import type { Page, Post } from "@/lib/types";
import { PageHeader } from "@/components/page-header";
import { PostList } from "@/components/post-list";
import { PostSkeletons } from "@/components/skeletons";
import { EmptyState } from "@/components/ui";

export const metadata: Metadata = { title: "Bookmarks" };

export default function BookmarksPage() {
  return (
    <>
      <PageHeader title="Bookmarks" subtitle="Only you can see these" back={false} />
      <Suspense fallback={<PostSkeletons />}>
        <Saved />
      </Suspense>
    </>
  );
}

async function Saved() {
  const [me, posts] = await Promise.all([getMe(), api<Page<Post>>("/bookmarks")]);

  return (
    <PostList
      endpoint="/bookmarks"
      initial={posts}
      viewer={me}
      empty={<EmptyState title="Save posts for later">Use the bookmark button under any post and it will be kept here.</EmptyState>}
    />
  );
}
