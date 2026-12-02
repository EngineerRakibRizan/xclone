import { Suspense } from "react";
import type { Metadata } from "next";
import { Logo } from "@/components/logo";
import { DashNav } from "./dash-nav";

export const metadata: Metadata = { title: { default: "Dashboard", template: "%s | Dashboard" }, robots: { index: false } };

export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  return (
    <div className="mx-auto flex min-h-dvh w-full max-w-[1280px] flex-col md:flex-row">
      <aside className="shrink-0 border-line px-4 py-4 md:sticky md:top-0 md:h-dvh md:w-[232px] md:border-r md:py-6">
        <div className="mb-4 px-2 md:mb-7">
          <Logo size={26} />
        </div>
        <Suspense fallback={<div className="skeleton h-10" />}>
          <DashNav />
        </Suspense>
      </aside>
      <main className="min-w-0 flex-1 px-4 pb-16 pt-2 md:px-8 md:pt-7">{children}</main>
    </div>
  );
}
