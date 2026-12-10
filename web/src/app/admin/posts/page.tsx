import { Suspense } from "react";
import type { Metadata } from "next";
import type { PageMeta, StaffAccount, StaffPost } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { staff } from "../guard";
import { Posts } from "./posts";

export const metadata: Metadata = { title: "Posts" };

export default function PostsPage({ searchParams }: PageProps<"/admin/posts">) {
  return (
    <>
      <PageHead title="Posts" description="Publish and reply as the business, pin an announcement, and see everything members write." />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Loaded searchParams={searchParams} />
      </Suspense>
    </>
  );
}

async function Loaded({ searchParams }: { searchParams: PageProps<"/admin/posts">["searchParams"] }) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : "";
  const kind = typeof params.kind === "string" ? params.kind : "all";
  const page = typeof params.page === "string" ? params.page : "1";

  const result = await staff<{ data: StaffPost[]; meta: PageMeta; business: StaffAccount; pinned_post_id: number | null }>(
    `/posts?q=${encodeURIComponent(q)}&kind=${encodeURIComponent(kind)}&page=${encodeURIComponent(page)}`,
  );

  return <Posts key={`${q}|${kind}|${page}`} initial={result.data} meta={result.meta} business={result.business} q={q} kind={kind} />;
}
