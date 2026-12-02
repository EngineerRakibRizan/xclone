"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { LayoutDashboard, LogOut, Network, SlidersHorizontal } from "lucide-react";
import { hardNavigate } from "@/lib/browser";
import { request } from "@/lib/client";
import { cx } from "@/lib/format";

const ITEMS = [
  { href: "/", label: "Overview", icon: LayoutDashboard },
  { href: "/networks", label: "Networks", icon: Network },
  { href: "/settings", label: "AI and email", icon: SlidersHorizontal },
];

export function DashNav() {
  // The address bar shows "/networks"; the route itself lives under /platform.
  const path = usePathname().replace(/^\/platform/, "") || "/";

  return (
    <nav aria-label="Dashboard" className="flex gap-1 overflow-x-auto md:flex-col">
      {ITEMS.map(({ href, label, icon: Icon }) => {
        const active = href === "/" ? path === "/" : path.startsWith(href);
        return (
          <Link
            key={href}
            href={href}
            aria-current={active ? "page" : undefined}
            className={cx(
              "flex h-10 shrink-0 items-center gap-3 rounded-xl px-3 text-[0.9375rem] transition-colors",
              active ? "bg-ink/[0.07] font-bold text-ink" : "font-medium text-ink-2 hover:bg-ink/[0.04]",
            )}
          >
            <Icon size={18} aria-hidden="true" />
            {label}
          </Link>
        );
      })}
      <button
        type="button"
        onClick={async () => {
          await request("/api/padmin-session/logout", { method: "POST" }).catch(() => null);
          hardNavigate("/login");
        }}
        className="flex h-10 shrink-0 items-center gap-3 rounded-xl px-3 text-[0.9375rem] font-medium text-ink-2 transition-colors hover:bg-ink/[0.04] md:mt-4"
      >
        <LogOut size={18} aria-hidden="true" />
        Sign out
      </button>
    </nav>
  );
}
