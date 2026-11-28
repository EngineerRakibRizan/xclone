import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { api, ApiError, getMe } from "@/lib/api";
import type { Page, Post } from "@/lib/types";
import { PageHeader } from "@/components/page-header";
import { PostSkeletons } from "@/components/skeletons";
import { Thread } from "./thread";

export const metadata: Metadata = { title: "Post" };

export default function PostPage(props: PageProps<"/post/[id]">) {
  return (
    <>
      <PageHeader title="Post" />
      <Suspense fallback={<PostSkeletons count={3} />}>
        <PostThread params={props.params} />
      </Suspense>
    </>
  );
}

async function PostThread({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  if (!/^\d{1,18}$/.test(id)) {
    notFound();
  }

  const [me, thread, replies] = await Promise.all([
    getMe(),
    api<{ data: Post; ancestors: Post[] }>(`/posts/${id}`),
    api<Page<Post>>(`/posts/${id}/replies`),
  ]).catch((error: unknown) => {
    if (error instanceof ApiError && error.status === 404) {
      notFound();
    }
    throw error;
  });

  return <Thread me={me} post={thread.data} ancestors={thread.ancestors} initialReplies={replies} />;
}
