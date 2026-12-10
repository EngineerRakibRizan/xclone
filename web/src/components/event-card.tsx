import Link from "next/link";
import { ArrowDownRight, ArrowUpRight, BadgeCheck, FlaskConical, Newspaper } from "lucide-react";
import { cx } from "@/lib/format";
import type { PostEvent } from "@/lib/types";

const price = new Intl.NumberFormat("en", { minimumFractionDigits: 2, maximumFractionDigits: 5 });

function clock(iso: string): string {
  return new Date(iso).toLocaleString("en", { hour: "numeric", minute: "2-digit", day: "numeric", month: "short" });
}

/**
 * The verified record a post is talking about. Figures here come straight
 * from the data provider. AI-written text above it is commentary and is not
 * allowed to contain prices at all, so the two can't be confused.
 */
export function EventCard({ event, compact = false }: { event: PostEvent; compact?: boolean }) {
  // In a feed, a headline is one quiet line that opens the story's page, so
  // several posts about the same story do not stack the same card.
  if (event.kind === "news" && compact && !event.image_url) {
    return (
      <Link
        href={`/news/${event.id}`}
        data-interactive
        className="mt-2 flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-[0.875rem] leading-snug transition-colors hover:bg-surface"
      >
        <Newspaper size={15} className="shrink-0 text-ink-3" aria-hidden="true" />
        <span className="min-w-0 truncate font-semibold text-ink">{event.title}</span>
        <span className="shrink-0 text-ink-3">{event.source}</span>
      </Link>
    );
  }

  if (event.kind === "news") {
    const content = (
      <>
        {event.image_url ? (
          /* eslint-disable-next-line @next/next/no-img-element */
          <img src={event.image_url} alt="" loading="lazy" className="aspect-[16/9] w-full object-cover" />
        ) : null}
        <span className="block px-3.5 py-3">
          <span className="flex items-center gap-1.5 text-[0.8125rem] text-ink-3">
            <Newspaper size={14} aria-hidden="true" /> {event.source}
          </span>
          <span className="mt-1 block font-semibold leading-snug text-ink">{event.title}</span>
        </span>
      </>
    );

    // Opens the story's page here, which carries the link out to the report.
    return (
      <Link href={`/news/${event.id}`} data-interactive className="mt-3 block overflow-hidden rounded-2xl border border-line transition-colors hover:bg-surface">
        {content}
      </Link>
    );
  }

  const change = event.change_pct ?? 0;
  const up = change >= 0;
  const Arrow = up ? ArrowUpRight : ArrowDownRight;

  return (
    <div data-interactive className="mt-3 cursor-default overflow-hidden rounded-2xl border border-line">
      <div className="flex items-start justify-between gap-4 px-3.5 pt-3">
        <div className="min-w-0">
          <p className="text-[0.8125rem] font-semibold text-ink-3">{event.symbol}</p>
          <p className="mt-0.5 text-[1.5rem] font-bold leading-none tracking-[-0.02em] text-ink">
            {event.price !== null ? price.format(event.price) : "—"}
            {event.currency ? <span className="ml-1.5 text-[0.8125rem] font-semibold tracking-normal text-ink-3">{event.currency}</span> : null}
          </p>
        </div>

        <div className="text-right">
          <p className={cx("inline-flex items-center gap-0.5 rounded-full px-2 py-1 text-[0.875rem] font-bold tabular-nums", up ? "bg-up/10 text-up" : "bg-down/10 text-down")}>
            <Arrow size={16} strokeWidth={2.6} aria-hidden="true" />
            <span className="sr-only">{up ? "Up" : "Down"}</span>
            {Math.abs(change).toFixed(2)}%
          </p>
          {event.window_minutes ? <p className="mt-1 text-[0.75rem] text-ink-3">in {event.window_minutes} min</p> : null}
        </div>
      </div>

      {event.simulated ? (
        <p className="mt-3 flex items-center gap-1.5 bg-accent-soft px-3.5 py-2 text-[0.75rem] font-medium text-ink">
          <FlaskConical size={13} aria-hidden="true" />
          Simulated data for development. Not a real price.
        </p>
      ) : (
        <p className="mt-3 flex items-center gap-1.5 border-t border-line px-3.5 py-2 text-[0.75rem] text-ink-3">
          <BadgeCheck size={14} className="text-up" aria-hidden="true" />
          Market data from {event.source}, <time dateTime={event.as_of} suppressHydrationWarning>{clock(event.as_of)}</time>
        </p>
      )}
    </div>
  );
}
