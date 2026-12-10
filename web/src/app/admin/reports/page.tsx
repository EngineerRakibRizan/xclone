import { Suspense } from "react";
import type { Metadata } from "next";
import type { ReportedPost } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { staff } from "../guard";
import { Reports } from "./reports";

export const metadata: Metadata = { title: "Reports" };

export default function ReportsPage({ searchParams }: PageProps<"/admin/reports">) {
  return (
    <>
      <PageHead title="Reports" description="Posts that members asked you to look at. Decide once per post: it can stay, it goes, or it goes and its author is suspended." />
      <Suspense fallback={<div className="skeleton h-[420px] rounded-2xl" />}>
        <Loaded searchParams={searchParams} />
      </Suspense>
    </>
  );
}

async function Loaded({ searchParams }: { searchParams: PageProps<"/admin/reports">["searchParams"] }) {
  const params = await searchParams;
  const settled = params.status === "settled";
  const { data } = await staff<{ data: ReportedPost[] }>(`/reports?status=${settled ? "settled" : "open"}`);

  return <Reports key={settled ? "settled" : "open"} initial={data} settled={settled} />;
}
