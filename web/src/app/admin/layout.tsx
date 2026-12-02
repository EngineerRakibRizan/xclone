import { Suspense } from "react";
import type { Metadata } from "next";
import { BrandLogo } from "@/components/brand";
import { Pill } from "@/components/admin/kit";
import { DashShell } from "@/components/admin/shell";
import { SideNav } from "@/components/admin/side-nav";

export const metadata: Metadata = { title: { default: "Admin", template: "%s | Admin" }, robots: { index: false } };

/** A community's own admin dashboard. */
export default function AdminLayout({ children }: { children: React.ReactNode }) {
  return (
    <DashShell
      brand={
        <>
          <span className="min-w-0">
            <BrandLogo size={28} />
          </span>
          <Pill>Admin</Pill>
        </>
      }
      nav={
        <Suspense fallback={<div className="skeleton h-10" />}>
          <SideNav
            label="Admin sections"
            root="/admin"
            items={[
              { href: "/admin", label: "Dashboard", icon: "dashboard" },
              { href: "/admin/landing", label: "Landing page", icon: "landing" },
              { href: "/admin/members", label: "Members", icon: "members" },
              { href: "/admin/connections", label: "AI and email", icon: "settings" },
            ]}
            more={[
              { href: "/?preview=1", label: "View landing page", icon: "external", newTab: true },
              { href: "/home", label: "Back to the feed", icon: "feed" },
            ]}
          />
        </Suspense>
      }
    >
      {children}
    </DashShell>
  );
}
