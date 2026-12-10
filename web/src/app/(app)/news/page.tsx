import type { Metadata } from "next";
import { Suspense } from "react";
import { api } from "@/lib/api";
import type { Story } from "@/lib/types";
import { PageHeader } from "@/components/page-header";
import { StoryList } from "@/components/rails";
import { RowSkeletons } from "@/components/skeletons";
import { EmptyState } from "@/components/ui";

export const metadata: Metadata = { title: "Today's News" };

export default function NewsPage() {
  return (
    <>
      <PageHeader title="Today's News" subtitle="The stories people here are talking about" />
      <Suspense fallback={<RowSkeletons count={6} />}>
        <Stories />
      </Suspense>
    </>
  );
}

async function Stories() {
  const { data } = await api<{ data: Story[] }>("/news?limit=20");

  if (data.length === 0) {
    return <EmptyState title="No stories yet">Headlines show up here once people start posting about them.</EmptyState>;
  }

  return <StoryList stories={data} />;
}
