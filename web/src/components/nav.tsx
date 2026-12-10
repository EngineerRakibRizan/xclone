"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { Suspense } from "react";
import { Bookmark, Feather, House, Mail, Search, Settings, UserRound, type LucideIcon } from "lucide-react";
import { cx } from "@/lib/format";
import { BrandLogo } from "./brand";
import { UnreadBadge } from "./unread-badge";
import { buttonClass } from "./ui";

type Item = { href: string; label: string; icon: LucideIcon; match: (path: string) => boolean; badge?: boolean; /** Left off the phone's bottom bar, which has room for five. */ sideOnly?: boolean };

const ITEMS: Item[] = [
  { href: "/home", label: "Home", icon: House, match: (path) => path === "/home" },
  { href: "/explore", label: "Explore", icon: Search, match: (path) => path.startsWith("/explore") || path.startsWith("/news") },
  { href: "/messages", label: "Messages", icon: Mail, match: (path) => path.startsWith("/messages"), badge: true },
  { href: "/bookmarks", label: "Bookmarks", icon: Bookmark, match: (path) => path.startsWith("/bookmarks"), sideOnly: true },
  { href: "/profile", label: "Profile", icon: UserRound, match: (path) => path === "/profile" || path.startsWith("/u/") },
  { href: "/settings", label: "Settings", icon: Settings, match: (path) => path.startsWith("/settings") },
];

type Layout = "side" | "bottom";

/**
 * The links themselves are part of the static page shell. Only the "which one
 * is active" highlight depends on the address, so it streams in separately:
 * the fallback is the same links with none highlighted.
 */
function Links({ layout, pathname }: { layout: Layout; pathname: string | null }) {
  return ITEMS.filter((item) => layout === "side" || !item.sideOnly).map(({ href, label, icon: Icon, match, badge }) => {
    const active = pathname !== null && match(pathname);
    const icon = (
      <span className="relative flex">
        <Icon size={26} strokeWidth={active ? 2.5 : 1.75} aria-hidden="true" />
        {badge ? <UnreadBadge path="/conversations/unread" field="unread" label="unread conversations" /> : null}
      </span>
    );

    return layout === "side" ? (
      <Link key={href} href={href} aria-current={active ? "page" : undefined} aria-label={label} className="group flex py-1 xl:w-full">
        <span
          className={cx(
            "flex h-[50px] items-center gap-5 rounded-full px-3 text-[1.25rem] text-ink transition-colors duration-150 group-hover:bg-ink/[0.07] xl:pr-7",
            active ? "font-bold" : "font-normal",
          )}
        >
          {icon}
          <span className="hidden xl:inline">{label}</span>
        </span>
      </Link>
    ) : (
      <Link key={href} href={href} aria-current={active ? "page" : undefined} aria-label={label} className="flex h-[52px] items-center justify-center text-ink">
        {icon}
      </Link>
    );
  });
}

function ActiveLinks({ layout }: { layout: Layout }) {
  return <Links layout={layout} pathname={usePathname()} />;
}

function NavLinks({ layout }: { layout: Layout }) {
  return (
    <Suspense fallback={<Links layout={layout} pathname={null} />}>
      <ActiveLinks layout={layout} />
    </Suspense>
  );
}

/** Left column on desktop. Collapses to icons on medium screens. */
export function SideNav({ account, extra }: { account: React.ReactNode; extra?: React.ReactNode }) {
  return (
    <nav aria-label="Main" className="flex h-full flex-col items-center px-2 pb-3 pt-1 xl:items-start">
      <Link href="/home" aria-label="Home" className="mb-1 flex h-[50px] min-w-[50px] max-w-full items-center justify-center rounded-full transition-colors hover:bg-ink/[0.07] xl:px-[9px]">
        {/* The narrow rail has room for a square only; the wide rail shows a wordmark logo in full. */}
        <span className="flex xl:hidden">
          <BrandLogo size={32} compact />
        </span>
        <span className="hidden min-w-0 xl:flex">
          <BrandLogo size={32} wordmark={false} />
        </span>
      </Link>

      <NavLinks layout="side" />
      {extra}

      <Link href="/home#compose" aria-label="Write a post" className={cx(buttonClass("primary", "lg"), "mt-4 !size-[50px] !px-0 xl:!h-[52px] xl:!w-[90%]")}>
        <Feather size={22} className="xl:hidden" aria-hidden="true" />
        <span className="hidden xl:inline">Post</span>
      </Link>

      <div className="mt-auto w-full">{account}</div>
    </nav>
  );
}

/** Bottom bar on phones. */
export function BottomNav() {
  return (
    <nav aria-label="Main" className="grid grid-cols-5 border-t border-line bg-bg/90 pb-[env(safe-area-inset-bottom)] backdrop-blur-xl">
      <NavLinks layout="bottom" />
    </nav>
  );
}
