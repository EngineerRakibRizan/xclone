import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { adminApi } from "@/lib/admin-api";
import { count, plural } from "@/lib/format";
import type { AdminNetworkSummary } from "@/lib/types";
import { BrandTile } from "@/components/brand";
import { PageHead, Pill } from "@/components/admin/kit";
import { CreateNetwork } from "./create-network";

export const metadata: Metadata = { title: "Networks" };

export default function NetworksPage({ searchParams }: PageProps<"/platform/networks">) {
  return (
    <>
      <PageHead title="Networks" />
      <Suspense fallback={<div className="skeleton h-[360px] rounded-2xl" />}>
        <Networks searchParams={searchParams} />
      </Suspense>
    </>
  );
}

async function Networks({ searchParams }: { searchParams: PageProps<"/platform/networks">["searchParams"] }) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : "";
  const { data, meta } = await adminApi<{ data: AdminNetworkSummary[]; meta: { total: number } }>(`/networks?q=${encodeURIComponent(q)}`);

  return (
    <div className="space-y-5">
      <CreateNetwork startOpen={params.new === "1" || meta.total === 0} networks={data.map(({ id, name }) => ({ id, name }))} />

      <section aria-label="All networks" className="rounded-2xl border border-line bg-bg">
        <form className="flex items-center gap-3 border-b border-line px-5 py-3">
          <input name="q" defaultValue={q} placeholder="Search by name or address" aria-label="Search networks" className="h-10 w-full max-w-sm rounded-xl border border-ink/15 bg-bg px-3.5 text-ink placeholder:text-ink-3 focus:border-link focus:outline-none" />
          <span className="ml-auto shrink-0 text-[0.9375rem] text-ink-3">{plural(meta.total, "network")}</span>
        </form>

        {data.length === 0 ? (
          <p className="px-5 py-10 text-ink-2">{q ? "No network matches that search." : "No networks yet. Create the first one above."}</p>
        ) : (
          <ul>
            {data.map((network) => (
              <li key={network.id} className="border-b border-line last:border-b-0">
                <Link href={`/networks/${network.id}`} className="flex items-center gap-4 px-5 py-3.5 transition-colors hover:bg-ink/[0.03]">
                  <span style={{ ["--accent" as string]: network.accent_color, ["--accent-ink" as string]: "#fff" }}>
                    <BrandTile brand={{ name: network.name, logoUrl: network.logo_url, logoRatio: network.logo_ratio, logoPlate: network.logo_plate }} size={40} />
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-bold text-ink">{network.name}</span>
                    <span className="block truncate text-[0.9375rem] text-ink-3">{network.url.replace(/^https?:\/\//, "").replace(/\/$/, "")}</span>
                  </span>
                  <span className="hidden text-right text-[0.9375rem] text-ink-2 sm:block">
                    {plural(network.people_count, "person", "people")}
                    <span className="block text-ink-3">{count(network.posts_count)} posts</span>
                  </span>
                  <Pill tone={network.status === "active" ? "good" : "bad"}>{network.status === "active" ? "Active" : "Suspended"}</Pill>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
