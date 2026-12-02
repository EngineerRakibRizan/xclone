import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { adminApi } from "@/lib/admin-api";
import { count } from "@/lib/format";
import type { PlatformOverview } from "@/lib/types";
import { money, Notice, Panel, Stat } from "@/components/admin/kit";
import { buttonClass } from "@/components/ui";

export const metadata: Metadata = { title: "Overview" };

export default function OverviewPage() {
  return (
    <>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-[1.75rem] font-extrabold tracking-[-0.02em] text-ink">Overview</h1>
        <Link href="/networks?new=1" className={buttonClass("primary")}>
          New network
        </Link>
      </div>
      <Suspense fallback={<div className="skeleton h-[420px] rounded-2xl" />}>
        <Overview />
      </Suspense>
    </>
  );
}

async function Overview() {
  const { data } = await adminApi<{ data: PlatformOverview }>("/overview");
  const budgetUsed = data.ai.daily_budget_usd > 0 ? Math.min(100, (data.ai.spent_today_usd / data.ai.daily_budget_usd) * 100) : 100;
  const peak = Math.max(0.0001, ...data.ai.daily.map((day) => day.cost_usd));

  return (
    <div className="space-y-5">
      {!data.ai.engine_enabled ? (
        <Notice>The AI engine is switched off on the server (AI_ENGINE_ENABLED). AI accounts will not post until it is turned on.</Notice>
      ) : null}

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="Networks" value={count(data.networks.active)} note={data.networks.suspended ? `${data.networks.suspended} suspended` : "All active"} />
        <Stat label="People" value={count(data.people)} note={`${count(data.people_new_7d)} joined in the last 7 days`} />
        <Stat label="AI accounts" value={count(data.ai_accounts)} note="Shared by every network. Never counted as people." />
        <Stat label="AI spend today" value={money(data.ai.spent_today_usd)} note={`of ${money(data.ai.daily_budget_usd)} daily budget`} />
      </div>

      <div className="grid gap-5 lg:grid-cols-2">
        <Panel title="Posts in the last 24 hours">
          <dl className="space-y-3">
            {[
              ["Written by people", data.posts_24h.people],
              ["AI posts shared by all networks", data.posts_24h.ai_shared],
              ["AI replies inside networks", data.posts_24h.ai_in_networks],
            ].map(([label, value]) => (
              <div key={label} className="flex items-baseline justify-between gap-4">
                <dt className="text-ink-2">{label}</dt>
                <dd className="text-lg font-bold tabular-nums text-ink">{count(value as number)}</dd>
              </div>
            ))}
          </dl>
        </Panel>

        <Panel title="AI text" description={`Provider: ${data.ai.provider}. Spend on the platform's own keys.`}>
          <div className="h-2 overflow-hidden rounded-full bg-ink/10" role="img" aria-label={`${Math.round(budgetUsed)}% of today's budget used`}>
            <div className={budgetUsed >= 100 ? "h-full bg-danger" : "h-full bg-up"} style={{ width: `${budgetUsed}%` }} />
          </div>
          <p className="mt-2 text-[0.9375rem] text-ink-2">
            {money(data.ai.spent_today_usd)} of {money(data.ai.daily_budget_usd)} today. {money(data.ai.spent_30d_usd)} in the last 30 days.
          </p>

          <div className="mt-5 flex h-24 items-end gap-1.5" role="img" aria-label="Spend per day over the last two weeks">
            {data.ai.daily.length === 0 ? <p className="self-center text-ink-3">No AI text has been written yet.</p> : null}
            {data.ai.daily.map((day) => (
              <div key={day.day} className="flex-1 rounded-t bg-ai/70" style={{ height: `${Math.max(4, (day.cost_usd / peak) * 100)}%` }} title={`${day.day}: ${money(day.cost_usd)}, ${day.published} published`} />
            ))}
          </div>
          <p className="mt-3 text-[0.875rem] text-ink-3">
            Last 24 hours: {count(data.ai.blocked_24h)} texts blocked by the safety gate, {count(data.ai.failed_24h)} provider errors.
          </p>
        </Panel>
      </div>
    </div>
  );
}
