"use client";

import { useState } from "react";
import { count, cx } from "@/lib/format";

export type Series = { key: string; label: string; color: "people" | "ai" };
export type ChartDay = { day: string; values: Record<string, number> };

const FILL = { people: "var(--chart-people)", ai: "var(--chart-ai)" } as const;

const shortDay = (iso: string) => new Date(`${iso}T00:00:00Z`).toLocaleDateString("en", { day: "numeric", month: "short", timeZone: "UTC" });
const longDay = (iso: string) => new Date(`${iso}T00:00:00Z`).toLocaleDateString("en", { weekday: "short", day: "numeric", month: "short", timeZone: "UTC" });

/** The smallest round number at or above the peak, so the axis reads cleanly. */
function niceMax(peak: number, whole: boolean): number {
  if (peak <= 0) return whole ? 4 : 1;
  const power = 10 ** Math.floor(Math.log10(peak));
  const step = [1, 2, 4, 5, 10].find((multiple) => multiple * power >= peak) ?? 10;
  const top = step * power;
  return whole ? Math.max(4, top) : top;
}

/**
 * Columns per day for the last two weeks. One measure per chart, so there is
 * a single axis; people and AI are separate columns, never stacked into one
 * total. Hover or focus a day for its figures, and a table of the same
 * numbers is there for screen readers.
 */
export function DayChart({ title, days, series, format = "count", empty }: { title: string; days: ChartDay[]; series: Series[]; format?: "count" | "money"; empty: string }) {
  const [active, setActive] = useState<number | null>(null);
  const show = (value: number) => (format === "money" ? `$${value.toFixed(value >= 100 ? 0 : 2)}` : count(value));

  const peak = Math.max(0, ...days.flatMap((day) => series.map((one) => day.values[one.key] ?? 0)));
  const top = niceMax(peak, format === "count");
  const ticks = [top, top / 2, 0];
  const current = active === null ? null : days[active];

  return (
    <figure className="m-0">
      {series.length > 1 ? (
        <ul className="mb-4 flex flex-wrap gap-x-5 gap-y-1 text-[0.875rem] text-ink-2">
          {series.map((one) => (
            <li key={one.key} className="flex items-center gap-2">
              <span aria-hidden="true" className={cx("size-2.5", one.color === "ai" ? "rounded-[28%]" : "rounded-full")} style={{ background: FILL[one.color] }} />
              {one.label}
            </li>
          ))}
        </ul>
      ) : null}

      <div className="relative" onMouseLeave={() => setActive(null)}>
        <div className="flex h-[168px] gap-2" aria-hidden="true">
          {/* Axis values */}
          <div className="flex w-9 shrink-0 flex-col justify-between pb-0 text-right text-[0.75rem] tabular-nums leading-none text-ink-3">
            {ticks.map((tick) => (
              <span key={tick} className="first:-translate-y-1/2 last:translate-y-1/2">
                {show(tick)}
              </span>
            ))}
          </div>

          <div className="relative min-w-0 flex-1">
            {/* Gridlines */}
            <div className="pointer-events-none absolute inset-0 flex flex-col justify-between">
              {ticks.map((tick) => (
                <span key={tick} className={cx("block h-px w-full", tick === 0 ? "bg-ink/25" : "bg-ink/[0.08]")} />
              ))}
            </div>

            <div className="absolute inset-0 flex">
              {days.map((day, index) => (
                <button
                  key={day.day}
                  type="button"
                  tabIndex={-1}
                  onMouseEnter={() => setActive(index)}
                  onFocus={() => setActive(index)}
                  onBlur={() => setActive(null)}
                  className={cx("flex h-full min-w-0 flex-1 items-end justify-center gap-0.5 rounded-t-md px-px transition-colors", active === index && "bg-ink/[0.05]")}
                >
                  {series.map((one) => {
                    const value = day.values[one.key] ?? 0;
                    return (
                      <span
                        key={one.key}
                        className="block w-full max-w-[18px] rounded-t-[4px]"
                        style={{ height: value > 0 ? `max(3px, ${(value / top) * 100}%)` : 0, background: FILL[one.color] }}
                      />
                    );
                  })}
                </button>
              ))}
            </div>

            {peak === 0 ? <p className="absolute inset-x-0 top-[38%] text-center text-[0.9375rem] text-ink-3">{empty}</p> : null}

            {current && active !== null ? (
              <div
                role="status"
                className="pointer-events-none absolute top-0 z-10 w-max max-w-[220px] rounded-xl bg-ink px-3 py-2 text-[0.8125rem] text-bg shadow-pop"
                style={active < days.length / 2 ? { left: `calc(${((active + 1) / days.length) * 100}% + 4px)` } : { right: `calc(${((days.length - active) / days.length) * 100}% + 4px)` }}
              >
                <p className="font-semibold">{longDay(current.day)}</p>
                {series.map((one) => (
                  <p key={one.key} className="mt-0.5 flex items-center gap-2">
                    <span aria-hidden="true" className={cx("size-2", one.color === "ai" ? "rounded-[28%]" : "rounded-full")} style={{ background: FILL[one.color] }} />
                    <span className="opacity-80">{one.label}</span>
                    <span className="ml-auto pl-3 font-semibold tabular-nums">{show(current.values[one.key] ?? 0)}</span>
                  </p>
                ))}
              </div>
            ) : null}
          </div>
        </div>

        {/* Dates: first, middle and last, so they never collide */}
        <div className="ml-11 mt-2 flex justify-between text-[0.75rem] text-ink-3" aria-hidden="true">
          <span>{shortDay(days[0].day)}</span>
          <span>{shortDay(days[Math.floor(days.length / 2)].day)}</span>
          <span>Today</span>
        </div>
      </div>

      {/* Wrapped: a table ignores the clipping that hides it from sight, and would stretch the page. */}
      <div className="sr-only">
      <table>
        <caption>{title}, per day</caption>
        <thead>
          <tr>
            <th scope="col">Day</th>
            {series.map((one) => (
              <th key={one.key} scope="col">
                {one.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {days.map((day) => (
            <tr key={day.day}>
              <th scope="row">{longDay(day.day)}</th>
              {series.map((one) => (
                <td key={one.key}>{show(day.values[one.key] ?? 0)}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      </div>
    </figure>
  );
}
