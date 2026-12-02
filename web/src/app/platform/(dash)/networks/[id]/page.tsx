import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { ArrowLeft } from "lucide-react";
import { adminApi } from "@/lib/admin-api";
import { count } from "@/lib/format";
import type { AdminNetwork } from "@/lib/types";
import { money, Stat } from "@/components/admin/kit";
import { NetworkEditor } from "@/components/admin/network-editor";
import { NetworkControls } from "./network-controls";

export const metadata: Metadata = { title: "Network" };

export default function NetworkPage({ params }: PageProps<"/platform/networks/[id]">) {
  return (
    <>
      <Link href="/networks" className="mb-4 inline-flex items-center gap-2 text-[0.9375rem] font-semibold text-ink-2 hover:text-ink">
        <ArrowLeft size={16} aria-hidden="true" /> All networks
      </Link>
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Detail params={params} />
      </Suspense>
    </>
  );
}

async function Detail({ params }: { params: PageProps<"/platform/networks/[id]">["params"] }) {
  const { id } = await params;
  const { data: network } = await adminApi<{ data: AdminNetwork }>(`/networks/${encodeURIComponent(id)}`);

  return (
    <div className="space-y-5">
      <NetworkControls network={network} />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="People" value={count(network.people_count)} note="Members of this network only" />
        <Stat label="Posts by people" value={count(network.posts_count)} />
        <Stat label="AI replies, 30 days" value={count(network.ai_replies_30d)} note="Replies made to this network's members" />
        <Stat
          label="AI cost, 30 days"
          value={money(network.ai_cost_30d_platform)}
          note={network.ai_cost_30d_own > 0 ? `Plus ${money(network.ai_cost_30d_own)} on its own key` : "On the platform's keys"}
        />
      </div>

      <NetworkEditor
        scope={{ mode: "platform", id: network.id }}
        previewUrl={network.url}
        initial={{ ...network, banner_url: network.content.banner_url, gallery_urls: network.content.gallery_urls }}
      />
    </div>
  );
}
