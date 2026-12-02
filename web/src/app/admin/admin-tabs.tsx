"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { cx } from "@/lib/format";

const TABS = [
  { href: "/admin", label: "Overview" },
  { href: "/admin/landing", label: "Landing page" },
  { href: "/admin/members", label: "Members" },
  { href: "/admin/connections", label: "AI and email" },
];

export function AdminTabs() {
  const path = usePathname();

  return (
    <nav aria-label="Admin sections" className="-mb-px flex gap-1 overflow-x-auto">
      {TABS.map((tab) => {
        const active = tab.href === "/admin" ? path === "/admin" : path.startsWith(tab.href);
        return (
          <Link
            key={tab.href}
            href={tab.href}
            aria-current={active ? "page" : undefined}
            className={cx(
              "shrink-0 border-b-[3px] px-3 pb-3 pt-2 text-[0.9375rem] transition-colors",
              active ? "border-accent font-bold text-ink" : "border-transparent font-medium text-ink-2 hover:text-ink",
            )}
          >
            {tab.label}
          </Link>
        );
      })}
    </nav>
  );
}
