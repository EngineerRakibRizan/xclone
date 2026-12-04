import Link from "next/link";
import type { PageMeta } from "@/lib/types";
import { buttonClass } from "@/components/ui";

/** Previous and next links that keep the page's current filters. */
export function Pager({ meta, params, path }: { meta: PageMeta; params: Record<string, string>; path: string }) {
  if (meta.last_page <= 1) {
    return null;
  }

  const href = (page: number) => `${path}?${new URLSearchParams({ ...params, page: String(page) })}`;

  return (
    <nav aria-label="Pages" className="flex items-center justify-between gap-4 border-t border-line px-5 py-3 text-[0.875rem] text-ink-2">
      <span>
        Page {meta.page} of {meta.last_page}
      </span>
      <span className="flex gap-2">
        {meta.page > 1 ? (
          <Link href={href(meta.page - 1)} className={buttonClass("outline", "sm")}>
            Previous
          </Link>
        ) : null}
        {meta.page < meta.last_page ? (
          <Link href={href(meta.page + 1)} className={buttonClass("outline", "sm")}>
            Next
          </Link>
        ) : null}
      </span>
    </nav>
  );
}

export const filterSelect = "h-10 rounded-xl border border-ink/15 bg-bg px-3 text-[0.9375rem] text-ink focus:border-link focus:outline-none";

/** The filters a page was opened with, as plain strings, dropping empty ones. */
export function cleanParams(params: Record<string, string | string[] | undefined>, keys: string[]): Record<string, string> {
  const kept: Record<string, string> = {};
  for (const key of keys) {
    const value = params[key];
    if (typeof value === "string" && value !== "") {
      kept[key] = value;
    }
  }
  return kept;
}
