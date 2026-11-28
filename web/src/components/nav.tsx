"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { Suspense } from "react";
import { Compass, House, Settings, SquarePen, UserRound, type LucideIcon } from "lucide-react";
import { cx } from "@/lib/format";
import { Logo } from "./logo";
import { buttonClass } from "./ui";

type Item = { href: string; label: string; icon: LucideIcon; match: (path: string) => boolean };

const ITEMS: Item[] = [
  { href: "/home", label: "Home", icon: House, match: (path) => path === "/home" },
  { href: "/explore", label: "Explore", icon: Compass, match: (path) => path.startsWith("/explore") },
  { href: "/profile", label: "Profile", icon: UserRound, match: (path) => path === "/profile" },
  { href: "/settings", label: "Settings", icon: Settings, match: (path) => path.startsWith("/settings") },
];

type Layout = "side" | "bottom";

/**
 * The links themselves are part of the static page shell. Only the "which one
 * is active" highlight depends on the address, so it streams in separately:
 * the fallback is the same links with none highlighted.
 */
function Links({ layout, pathname }: { layout: Layout; pathname: string | null }) {
  return ITEMS.map(({ href, label, icon: Icon, match }) => {
    const active = pathname !== null && match(pathname);

    return layout === "side" ? (
      <Link
        key={href}
        href={href}
        aria-current={active ? "page" : undefined}
        aria-label={label}
        className={cx(
          "flex h-12 items-center gap-4 rounded-full px-3 text-[1.1rem] transition-colors hover:bg-surface xl:pr-6",
          active ? "font-bold text-ink" : "text-ink-2",
        )}
      >
        <Icon size={24} strokeWidth={active ? 2.4 : 1.9} aria-hidden="true" />
        <span className="hidden xl:inline">{label}</span>
      </Link>
    ) : (
      <Link
        key={href}
        href={href}
        aria-current={active ? "page" : undefined}
        className={cx("flex h-14 flex-col items-center justify-center gap-0.5 text-[0.68rem]", active ? "font-bold text-ink" : "text-ink-3")}
      >
        <Icon size={22} strokeWidth={active ? 2.4 : 1.9} aria-hidden="true" />
        {label}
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
export function SideNav({ account }: { account: React.ReactNode }) {
  return (
    <nav aria-label="Main" className="flex h-full flex-col gap-1 px-2 py-3 xl:px-3">
      <Link href="/home" className="mb-2 flex h-12 items-center rounded-full px-3" aria-label="Home">
        <span className="xl:hidden">
          <Logo wordmark={false} size={30} />
        </span>
        <span className="hidden xl:inline-flex">
          <Logo size={30} />
        </span>
      </Link>

      <NavLinks layout="side" />

      <Link href="/home#compose" className={cx(buttonClass("primary", "lg"), "mt-3 !px-0 xl:!px-6")} aria-label="Write a post">
        <SquarePen size={20} className="xl:hidden" aria-hidden="true" />
        <span className="hidden xl:inline">Post</span>
      </Link>

      <div className="mt-auto">{account}</div>
    </nav>
  );
}

/** Bottom bar on phones. */
export function BottomNav() {
  return (
    <nav aria-label="Main" className="grid grid-cols-4 border-t border-line bg-bg pb-[env(safe-area-inset-bottom)]">
      <NavLinks layout="bottom" />
    </nav>
  );
}
