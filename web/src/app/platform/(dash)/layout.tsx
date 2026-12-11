import { Suspense } from "react";
import type { Metadata } from "next";
import { Logo } from "@/components/logo";
import { DashShell } from "@/components/admin/shell";
import { SideNav } from "@/components/admin/side-nav";

export const metadata: Metadata = { title: { default: "Dashboard", template: "%s | Dashboard" }, robots: { index: false } };

export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  return (
    <DashShell
      brand={<Logo size={26} />}
      nav={
        <Suspense fallback={<div className="skeleton h-10" />}>
          <SideNav
            label="Dashboard"
            root="/"
            strip="/platform"
            items={[
              { href: "/", label: "Overview", icon: "dashboard" },
              { href: "/networks", label: "Networks", icon: "networks" },
              { href: "/profiles", label: "Profiles", icon: "profiles" },
              { href: "/photos", label: "Profile photos", icon: "photos" },
              { href: "/users", label: "Users", icon: "members" },
              { href: "/reports", label: "Reports", icon: "reports" },
              { href: "/writing", label: "Writing", icon: "writing" },
              { href: "/ai-activity", label: "AI activity", icon: "activity" },
              { href: "/messages", label: "Messages", icon: "messages" },
              { href: "/settings", label: "AI and email", icon: "settings" },
            ]}
            signOut={{ url: "/api/padmin-session/logout", then: "/login" }}
          />
        </Suspense>
      }
    >
      {children}
    </DashShell>
  );
}
