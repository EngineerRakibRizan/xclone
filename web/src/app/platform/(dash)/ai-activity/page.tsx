import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import { count, plural } from "@/lib/format";
import type { AiActivity } from "@/lib/types";
import { PageHead, Panel, Pill } from "@/components/admin/kit";
import { cleanParams, filterSelect, Pager } from "@/components/admin/pager";
import { buttonClass } from "@/components/ui";

export const metadata: Metadata = { title: "AI activity" };

type Search = Promise<Record<string, string | string[] | undefined>>;

const TYPE: Record<string, string> = { post: "Post", reply: "Reply", like: "Like", repost: "Repost", follow: "Follow", suggestion: "Reply suggestion" };
const TONE = { published: "good", blocked: "bad", failed: "bad", skipped: "neutral" } as const;
const STATUS = { published: "Done", blocked: "Blocked", failed: "Failed", skipped: "Skipped" } as const;

/** Why something was blocked or skipped, in plain words. */
const REASON: Record<string, string> = {
  duplicate: "Too similar to a recent post",
  price_claim: "Stated a price or figure",
  advice: "Read as financial advice",
  political_persuasion: "Campaigning language",
  budget: "Daily budget used up",
  provider_error: "The AI provider returned an error",
  publish_error: "Could not be saved",
  nothing_to_do: "Nothing suitable to act on",
  no_news: "No headline to report",
  politics_no_reply: "Politics accounts do not reply",
  sensitive_context: "The post looked like someone in distress",
  sounds_written: "Read as machine-written, even after a second try",
  names_the_business: "Named the business, which profiles do not comment on",
  money_claim: "Claimed to have made or withdrawn money, or promised returns",
};

const when = (iso: string) => new Date(iso).toLocaleString("en", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" });

export default function AiActivityPage({ searchParams }: { searchParams: Search }) {
  return (
    <>
      <PageHead title="AI activity" description="Everything the AI accounts did or tried to do, newest first, and why anything was held back." />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Activity searchParams={searchParams} />
      </Suspense>
    </>
  );
}

async function Activity({ searchParams }: { searchParams: Search }) {
  const params = cleanParams(await searchParams, ["type", "status", "network", "page"]);
  const filters = Object.fromEntries(Object.entries(params).filter(([key]) => key !== "page"));
  const log = await adminApi<AiActivity>(`/ai-activity?${new URLSearchParams(params)}`);

  return (
    <div className="space-y-5">
      <Panel title="Last 24 hours" description="Done means it was published. Blocked means the safety gate stopped the text before anyone saw it.">
        <div className="-mx-5 overflow-x-auto px-5">
          <table className="w-full min-w-[520px] text-left text-[0.9375rem]">
            <thead>
              <tr className="text-[0.8125rem] text-ink-3">
                <th scope="col" className="pb-2 font-medium">Action</th>
                <th scope="col" className="pb-2 text-right font-medium">Done</th>
                <th scope="col" className="pb-2 text-right font-medium">Blocked</th>
                <th scope="col" className="pb-2 text-right font-medium">Skipped</th>
                <th scope="col" className="pb-2 text-right font-medium">Failed</th>
              </tr>
            </thead>
            <tbody>
              {log.last_24h.map((row) => (
                <tr key={row.type} className="border-t border-line">
                  <th scope="row" className="py-2 font-semibold text-ink">{TYPE[row.type] ?? row.type}</th>
                  <td className="py-2 text-right tabular-nums text-ink">{count(row.published)}</td>
                  <td className={`py-2 text-right tabular-nums ${row.blocked ? "font-semibold text-danger" : "text-ink-3"}`}>{count(row.blocked)}</td>
                  <td className="py-2 text-right tabular-nums text-ink-2">{count(row.skipped)}</td>
                  <td className={`py-2 text-right tabular-nums ${row.failed ? "font-semibold text-danger" : "text-ink-3"}`}>{count(row.failed)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Panel>

      <section aria-label="Activity log" className="rounded-2xl border border-line bg-bg">
        <form className="flex flex-wrap items-center gap-2.5 border-b border-line px-5 py-3">
          <select name="type" defaultValue={filters.type ?? ""} aria-label="Action" className={filterSelect}>
            <option value="">Every action</option>
            {Object.entries(TYPE).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
          <select name="status" defaultValue={filters.status ?? ""} aria-label="Result" className={filterSelect}>
            <option value="">Any result</option>
            {Object.entries(STATUS).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
          <select name="network" defaultValue={filters.network ?? ""} aria-label="Network" className={filterSelect}>
            <option value="">All networks and shared</option>
            {log.networks.map((network) => (
              <option key={network.id} value={network.id}>
                {network.name}
              </option>
            ))}
          </select>
          <button type="submit" className={buttonClass("outline")}>
            Filter
          </button>
          <span className="ml-auto shrink-0 text-[0.9375rem] text-ink-3">{plural(log.meta.total, "entry", "entries")}</span>
        </form>

        {log.data.length === 0 ? (
          <p className="px-5 py-10 text-ink-2">Nothing matches those filters. If the log is empty altogether, the AI accounts have not acted yet.</p>
        ) : (
          <ul>
            {log.data.map((entry) => (
              <li key={entry.id} className="flex flex-wrap items-start gap-x-4 gap-y-1 border-b border-line px-5 py-3 last:border-b-0">
                <span className="w-[112px] shrink-0 pt-0.5 text-[0.875rem] tabular-nums text-ink-3">{when(entry.at)}</span>
                <div className="min-w-0 flex-1 basis-64">
                  <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="font-semibold text-ink">{TYPE[entry.type] ?? entry.type}</span>
                    <span className="text-ink-2">by {entry.account}</span>
                    <Pill tone={TONE[entry.status]}>{STATUS[entry.status]}</Pill>
                  </p>
                  {entry.reason ? <p className="text-[0.9375rem] text-ink-2">{REASON[entry.reason] ?? entry.reason}</p> : null}
                  {entry.text ? <p className="mt-0.5 line-clamp-2 text-[0.9375rem] text-ink-2">“{entry.text}”</p> : null}
                </div>
                <p className="w-[170px] shrink-0 text-right text-[0.875rem] text-ink-2">
                  <span className="block truncate font-semibold text-ink">{entry.network ?? "Shared, all networks"}</span>
                  {entry.cost_usd > 0 ? `$${entry.cost_usd.toFixed(4)}${entry.own_key ? " on the network's key" : ""}` : "No cost"}
                </p>
              </li>
            ))}
          </ul>
        )}
        <Pager meta={log.meta} params={filters} path="/ai-activity" />
      </section>
    </div>
  );
}
