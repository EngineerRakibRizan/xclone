import { Suspense } from "react";
import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { getMe } from "@/lib/api";
import { BrandLogo } from "@/components/brand";
import { Pill } from "@/components/admin/kit";
import { DashShell } from "@/components/admin/shell";
import { SideNav, type NavItem } from "@/components/admin/side-nav";

export const metadata: Metadata = { title: "Operator console", robots: { index: false } };

/** For this community's operators and administrators. */
export default function ConsoleLayout({ children }: { children: React.ReactNode }) {
  return (
    <DashShell
      brand={
        <>
          <span className="flex min-w-0 flex-1 overflow-hidden">
            <BrandLogo size={28} />
          </span>
          <Pill>Console</Pill>
        </>
      }
      nav={
        <Suspense fallback={<div className="skeleton h-10" />}>
          <Menu />
        </Suspense>
      }
    >
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Guarded>{children}</Guarded>
      </Suspense>
    </DashShell>
  );
}

async function Menu() {
  const me = await getMe();
  const more: NavItem[] = [
    ...(me.role === "network_admin" ? [{ href: "/admin", label: "Community admin", icon: "admin" } as const] : []),
    { href: "/home", label: "Back to the feed", icon: "feed" },
  ];

  return <SideNav label="Console sections" root="/console" items={[{ href: "/console", label: "Conversations", icon: "console" }]} more={more} />;
}

/** Everyone else goes back to the feed. The API checks the role again itself. */
async function Guarded({ children }: { children: React.ReactNode }) {
  const me = await getMe();

  if (me.role !== "operator" && me.role !== "network_admin") {
    redirect("/home");
  }

  return children;
}
