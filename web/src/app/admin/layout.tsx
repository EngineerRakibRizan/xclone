import { Suspense } from "react";
import type { Metadata } from "next";
import { BrandLogo } from "@/components/brand";
import { Pill } from "@/components/admin/kit";
import { DashShell } from "@/components/admin/shell";
import { getMe } from "@/lib/api";
import { SideNav, type NavItem } from "@/components/admin/side-nav";

export const metadata: Metadata = { title: { default: "Admin", template: "%s | Admin" }, robots: { index: false } };

/** A business's own dashboard, for its administrators and operators. */
export default function AdminLayout({ children }: { children: React.ReactNode }) {
  return (
    <DashShell
      brand={
        <>
          <span className="flex min-w-0 flex-1 overflow-hidden">
            <BrandLogo size={28} />
          </span>
          <Pill>Admin</Pill>
        </>
      }
      nav={
        <Suspense fallback={<div className="skeleton h-10" />}>
          <Menu />
        </Suspense>
      }
    >
      {children}
    </DashShell>
  );
}

async function Menu() {
  const me = await getMe();
  const admin = me.role === "network_admin";

  const items: NavItem[] = [
    ...(admin ? [{ href: "/admin", label: "Dashboard", icon: "dashboard" } as const] : []),
    { href: "/admin/activity", label: "Activity", icon: "bell", badge: "activity" },
    { href: "/admin/posts", label: "Posts", icon: "posts" },
    { href: "/admin/reports", label: "Reports", icon: "reports", badge: "reports" },
    { href: "/admin/members", label: "Members", icon: "members" },
    ...(admin
      ? [
          { href: "/admin/landing", label: "Landing page", icon: "landing" } as const,
          { href: "/admin/connections", label: "Connections", icon: "settings" } as const,
        ]
      : []),
  ];

  return (
    <SideNav
      label="Dashboard sections"
      root="/admin"
      badgesFrom="/api/x/manage/badges"
      items={items}
      more={[
        { href: "/console", label: "Messages", icon: "console", badge: "messages" },
        { href: "/?preview=1", label: "View landing page", icon: "external", newTab: true },
        { href: "/home", label: "Back to the feed", icon: "feed" },
      ]}
    />
  );
}
