import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { ExternalLink } from "lucide-react";
import { api, ApiError, getMe } from "@/lib/api";
import { plural, timeAgoLong } from "@/lib/format";
import type { Page, Post, Story } from "@/lib/types";
import { PageHeader } from "@/components/page-header";
import { PostList } from "@/components/post-list";
import { PostSkeletons } from "@/components/skeletons";
import { EmptyState } from "@/components/ui";

export const metadata: Metadata = { title: "News" };

export default function StoryPage({ params }: { params: Promise<{ id: string }> }) {
  return (
    <>
      <PageHeader title="News" />
      <Suspense fallback={<PostSkeletons />}>
        <StoryView params={params} />
      </Suspense>
    </>
  );
}

async function StoryView({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  if (!/^\d+$/.test(id)) {
    notFound();
  }

  let story: Story;
  let posts: Page<Post>;
  const me = await getMe();

  try {
    [{ data: story }, posts] = await Promise.all([api<{ data: Story }>(`/news/${id}`), api<Page<Post>>(`/news/${id}/posts`)]);
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) {
      notFound();
    }
    throw error;
  }

  return (
    <>
      <header className="border-b border-line px-4 pb-4 pt-1">
        <h2 className="text-[1.4375rem] font-extrabold leading-[1.2] tracking-[-0.015em] text-ink">{story.title}</h2>
        <p className="mt-2 text-ink-3">
          <time dateTime={story.published_at} suppressHydrationWarning>
            {timeAgoLong(story.published_at)}
          </time>
          {story.topic ? ` · ${story.topic}` : ""} · {plural(story.posts_count, "post")}
        </p>
        {story.url ? (
          <a
            href={story.url}
            target="_blank"
            rel="noopener noreferrer nofollow"
            className="mt-3 inline-flex h-9 items-center gap-2 rounded-full border border-ink/15 px-4 font-semibold text-ink transition-colors hover:bg-ink/[0.05]"
          >
            Read the report at {story.source} <ExternalLink size={15} aria-hidden="true" />
          </a>
        ) : (
          <p className="mt-2 text-ink-2">Reported by {story.source}</p>
        )}
        <p className="mt-3 text-[0.8125rem] leading-snug text-ink-3">The headline comes from {story.source}. The posts below are members&rsquo; own reactions to it.</p>
      </header>

      <PostList
        endpoint={`/news/${id}/posts`}
        initial={posts}
        viewer={me}
        hideEvent
        empty={<EmptyState title="Nobody has posted about this yet">Posts about this story will show up here.</EmptyState>}
      />
    </>
  );
}
