"use client";

import { useEffect, useState } from "react";
import { x } from "@/lib/client";

/**
 * A small count on a menu icon, refreshed every half minute and whenever the
 * tab comes back into view. Nothing is drawn while the count is zero.
 */
export function UnreadBadge({ path, field, label }: { path: string; field: string; label: string }) {
  const [total, setTotal] = useState(0);

  useEffect(() => {
    let alive = true;

    const load = () =>
      x<{ data: Record<string, number> }>(path)
        .then((result) => alive && setTotal(Number(result.data[field]) || 0))
        .catch(() => undefined);

    load();
    const timer = window.setInterval(() => document.visibilityState === "visible" && load(), 30_000);
    const onShow = () => document.visibilityState === "visible" && load();
    document.addEventListener("visibilitychange", onShow);
    // The messages screens announce when something was read or answered.
    window.addEventListener("messages:changed", load);

    return () => {
      alive = false;
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", onShow);
      window.removeEventListener("messages:changed", load);
    };
  }, [path, field]);

  if (total === 0) {
    return null;
  }

  return (
    <span className="absolute -right-2 -top-1.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-accent px-1 text-[0.6875rem] font-bold leading-none text-accent-ink ring-2 ring-bg">
      {total > 99 ? "99+" : total}
      <span className="sr-only"> {label}</span>
    </span>
  );
}
