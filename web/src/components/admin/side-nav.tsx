"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { Activity, ExternalLink, Images, Headset, Home, LayoutDashboard, LogOut, MessagesSquare, Network, PanelsTopLeft, ShieldCheck, SlidersHorizontal, Sparkles, UsersRound, type LucideIcon } from "lucide-react";
import { hardNavigate } from "@/lib/browser";
import { request } from "@/lib/client";
import { cx } from "@/lib/format";

/** Icons are chosen by name, so a server component can describe the menu. */
const ICONS = { dashboard: LayoutDashboard, networks: Network, settings: SlidersHorizontal, landing: PanelsTopLeft, members: UsersRound, feed: Home, external: ExternalLink, activity: Activity, messages: MessagesSquare, console: Headset, admin: ShieldCheck, profiles: Sparkles, photos: Images } satisfies Record<string, LucideIcon>;

export type NavItem = { href: string; label: string; icon: keyof typeof ICONS; newTab?: boolean };

const row = "flex h-10 shrink-0 items-center gap-3 rounded-xl px-3 text-[0.9375rem] transition-colors";
const idle = "font-medium text-ink-2 hover:bg-ink/[0.05] hover:text-ink";

/**
 * The dashboard menu: a column beside the page on wide screens, a row that
 * scrolls sideways on phones.
 */
export function SideNav({ label, items, more = [], root, strip, signOut }: { label: string; items: NavItem[]; more?: NavItem[]; root: string; strip?: string; signOut?: { url: string; then: string } }) {
  // The platform dashboard's address bar shows "/networks"; its routes live under /platform.
  const raw = usePathname();
  const path = (strip ? raw.replace(new RegExp(`^${strip}`), "") : raw) || "/";

  return (
    <nav aria-label={label} className="flex gap-1 overflow-x-auto md:h-full md:flex-col md:overflow-visible">
      {items.map(({ href, label: text, icon }) => {
        const Icon = ICONS[icon];
        const active = href === root ? path === root : path.startsWith(href);
        return (
          <Link key={href} href={href} aria-current={active ? "page" : undefined} className={cx(row, active ? "bg-ink/[0.08] font-bold text-ink" : idle)}>
            <Icon size={18} aria-hidden="true" />
            {text}
          </Link>
        );
      })}

      <div className="flex gap-1 md:mt-auto md:flex-col md:border-t md:border-line md:pt-3">
        {more.map(({ href, label: text, icon, newTab }) => {
          const Icon = ICONS[icon];
          return newTab ? (
            <a key={href} href={href} target="_blank" rel="noreferrer" className={cx(row, idle)}>
              <Icon size={18} aria-hidden="true" />
              {text}
            </a>
          ) : (
            <Link key={href} href={href} className={cx(row, idle)}>
              <Icon size={18} aria-hidden="true" />
              {text}
            </Link>
          );
        })}
        {signOut ? (
          <button
            type="button"
            onClick={async () => {
              await request(signOut.url, { method: "POST" }).catch(() => null);
              hardNavigate(signOut.then);
            }}
            className={cx(row, idle)}
          >
            <LogOut size={18} aria-hidden="true" />
            Sign out
          </button>
        ) : null}
      </div>
    </nav>
  );
}
