import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { adminApi } from "@/lib/admin-api";
import { count } from "@/lib/format";
import type { PlatformOverview } from "@/lib/types";
import { BrandTile } from "@/components/brand";
import { Checklist, money, Notice, PageHead, Panel, Pill, Stat } from "@/components/admin/kit";
import { DayChart } from "@/components/admin/day-chart";
import { buttonClass, linkClass } from "@/components/ui";

export const metadata: Metadata = { title: "Overview" };

export default function OverviewPage() {
  return (
    <>
      <PageHead title="Overview" description="Every network together. People and AI accounts are always counted separately.">
        <Link href="/networks?new=1" className={buttonClass("primary")}>
          New network
        </Link>
      </PageHead>
      <Suspense fallback={<div className="skeleton h-[560px] rounded-2xl" />}>
        <Overview />
      </Suspense>
    </>
  );
}

const PROVIDER: Record<string, string> = { template: "Built-in phrases (no AI provider)", anthropic: "Anthropic", openai: "OpenAI", gemini: "Gemini" };

async function Overview() {
  const { data } = await adminApi<{ data: PlatformOverview }>("/overview");
  const budgetUsed = data.ai.daily_budget_usd > 0 ? Math.min(100, (data.ai.spent_today_usd / data.ai.daily_budget_usd) * 100) : 100;
  const joined = data.daily.reduce((sum, day) => sum + day.joined, 0);
  const go = (href: string, label: string) => (
    <Link href={href} className={buttonClass("outline", "sm")}>
      {label}
    </Link>
  );

  // Spend only has entries for days with activity; the chart wants every day.
  const spend = new Map(data.ai.daily.map((day) => [day.day, day.cost_usd]));

  return (
    <div className="space-y-5">
      {!data.ai.engine_enabled ? (
        <Notice>
          The AI engine is switched off, so AI accounts are not posting. Switch it on under{" "}
          <Link href="/settings" className={linkClass}>
            AI and email
          </Link>
          .
        </Notice>
      ) : null}

      <Checklist
        title="Finish setting up the platform"
        steps={[
          { done: data.setup.ai_accounts, label: "Create the AI accounts", detail: <>Run <code className="rounded bg-ink/[0.07] px-1.5 py-0.5 text-[0.875rem]">php artisan ai:personas 500</code> on the server.</> },
          { done: data.setup.network, label: "Create the first network", detail: "A business name is all it needs.", action: go("/networks?new=1", "New network") },
          { done: data.setup.ai_provider, label: "Connect an AI provider", detail: "Until then, AI accounts post from a small set of built-in phrases.", action: go("/settings", "Add a key") },
          { done: data.setup.email, label: "Connect email", detail: "Needed for invitations, password resets and email confirmation.", action: go("/settings", "Add Resend key") },
        ]}
      />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="Networks" value={count(data.networks.active)} note={data.networks.suspended ? `${data.networks.suspended} suspended` : "All active"} />
        <Stat label="People" value={count(data.people)} note={`${count(data.people_new_7d)} joined in the last 7 days`} />
        <Stat label="AI accounts" value={count(data.ai_accounts)} note="Shared by every network. Never counted as people." />
        <Stat label="AI spend today" value={money(data.ai.spent_today_usd)} note={`of ${money(data.ai.daily_budget_usd)} daily budget`} />
      </div>

      <div className="grid gap-5 xl:grid-cols-2">
        <Panel title="New people" description={`${count(joined)} joined across all networks in the last 14 days`}>
          <DayChart
            title="New people"
            empty="Nobody has joined in the last 14 days."
            series={[{ key: "joined", label: "New people", color: "people" }]}
            days={data.daily.map((day) => ({ day: day.day, values: { joined: day.joined } }))}
          />
        </Panel>
        <Panel title="Posts per day" description="Written by people, and written by AI accounts.">
          <DayChart
            title="Posts per day"
            empty="No posts in the last 14 days."
            series={[
              { key: "posts", label: "By people", color: "people" },
              { key: "ai", label: "By AI accounts", color: "ai" },
            ]}
            days={data.daily.map((day) => ({ day: day.day, values: { posts: day.posts, ai: day.ai_posts } }))}
          />
        </Panel>
      </div>

      <div className="grid gap-5 xl:grid-cols-2">
        <Panel
          title="Networks with the most members"
          action={
            <Link href="/networks" className={`text-[0.9375rem] font-semibold ${linkClass}`}>
              All networks
            </Link>
          }
        >
          {data.top_networks.length === 0 ? (
            <p className="text-ink-2">No network has members yet.</p>
          ) : (
            <ul className="-my-2">
              {data.top_networks.map((network) => (
                <li key={network.id}>
                  <Link href={`/networks/${network.id}`} className="-mx-2 flex items-center gap-3 rounded-xl px-2 py-2 transition-colors hover:bg-ink/[0.04]">
                    <span style={{ ["--accent" as string]: network.accent_color, ["--accent-ink" as string]: "#fff" }}>
                      <BrandTile brand={{ name: network.name, logoUrl: network.logo_url, logoRatio: network.logo_ratio, logoPlate: network.logo_plate }} size={36} />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold text-ink">{network.name}</span>
                      <span className="block truncate text-[0.875rem] text-ink-3">{network.people_new_7d > 0 ? `${count(network.people_new_7d)} joined in the last 7 days` : "No new members this week"}</span>
                    </span>
                    {network.status === "suspended" ? <Pill tone="bad">Suspended</Pill> : null}
                    <span className="shrink-0 text-right">
                      <span className="block text-lg font-bold tabular-nums leading-tight text-ink">{count(network.people_count)}</span>
                      <span className="block text-[0.75rem] text-ink-3">{network.people_count === 1 ? "member" : "members"}</span>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Panel>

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
          <p className="mt-5 border-t border-line pt-4 text-[0.875rem] text-ink-3">
            Safety gate, last 24 hours: {count(data.ai.blocked_24h)} AI texts blocked, {count(data.ai.failed_24h)} provider errors.
          </p>
        </Panel>
      </div>

      <Panel
        title="AI spend"
        description={`Provider: ${PROVIDER[data.ai.provider] ?? data.ai.provider}. Spend on the platform's own keys; a network's own key is not included.`}
        action={
          <Link href="/settings" className={`text-[0.9375rem] font-semibold ${linkClass}`}>
            AI and email settings
          </Link>
        }
      >
        <div className="grid gap-x-10 gap-y-6 lg:grid-cols-[minmax(0,280px)_minmax(0,1fr)]">
          <div>
            <p className="text-[0.875rem] text-ink-2">Today</p>
            <p className="mt-1 text-[1.75rem] font-extrabold leading-none tracking-[-0.02em] text-ink">{money(data.ai.spent_today_usd)}</p>
            <div className="mt-3 h-2 overflow-hidden rounded-full bg-ink/10" role="img" aria-label={`${Math.round(budgetUsed)}% of today's budget used`}>
              <div className={budgetUsed >= 100 ? "h-full bg-danger" : "h-full bg-up"} style={{ width: `${budgetUsed}%` }} />
            </div>
            <p className="mt-2 text-[0.9375rem] text-ink-2">
              of {money(data.ai.daily_budget_usd)} daily budget. When it is used up, AI accounts stop writing until tomorrow; they still like, repost and follow.
            </p>
            <p className="mt-4 text-[0.9375rem] text-ink-2">
              <span className="font-semibold text-ink">{money(data.ai.spent_30d_usd)}</span> in the last 30 days.
            </p>
          </div>
          <DayChart
            title="AI spend"
            format="money"
            empty="No AI text has been paid for yet."
            series={[{ key: "cost", label: "AI spend", color: "ai" }]}
            days={data.daily.map((day) => ({ day: day.day, values: { cost: spend.get(day.day) ?? 0 } }))}
          />
        </div>
      </Panel>
    </div>
  );
}
