import { Suspense } from "react";
import type { Metadata } from "next";
import type { StaffActivity } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { staff } from "../guard";
import { ActivityFeed } from "./activity-feed";

export const metadata: Metadata = { title: "Activity" };

export default function ActivityPage() {
  return (
    <>
      <PageHead title="Activity" description="What members have posted, asked and reported, and who has joined. New since your last look is marked." />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Loaded />
      </Suspense>
    </>
  );
}

async function Loaded() {
  const { data } = await staff<{ data: StaffActivity }>("/activity");
  return <ActivityFeed initial={data} />;
}
