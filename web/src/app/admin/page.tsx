import { Suspense } from "react";
import type { Metadata } from "next";
import { count } from "@/lib/format";
import { money, Stat } from "@/components/admin/kit";
import { manage } from "./guard";

export const metadata: Metadata = { title: "Overview" };

type Overview = { people: number; people_new_7d: number; suspended: number; posts_7d: number; ai_replies_7d: number; own_key_cost_30d: number };

export default function AdminOverviewPage() {
  return (
    <Suspense fallback={<div className="skeleton h-40 rounded-2xl" />}>
      <OverviewStats />
    </Suspense>
  );
}

async function OverviewStats() {
  const { data } = await manage<{ data: Overview }>("/overview");

  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <Stat label="Members" value={count(data.people)} note={`${count(data.people_new_7d)} joined in the last 7 days`} />
      <Stat label="Posts by members, 7 days" value={count(data.posts_7d)} />
      <Stat label="AI replies to members, 7 days" value={count(data.ai_replies_7d)} note="AI accounts are labelled and never counted as members" />
      <Stat
        label="Suspended members"
        value={count(data.suspended)}
        note={data.own_key_cost_30d > 0 ? `${money(data.own_key_cost_30d)} spent on your own AI key in 30 days` : undefined}
      />
    </div>
  );
}
