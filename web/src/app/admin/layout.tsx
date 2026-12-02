import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { ArrowLeft } from "lucide-react";
import { BrandLogo } from "@/components/brand";
import { AdminTabs } from "./admin-tabs";

export const metadata: Metadata = { title: { default: "Admin", template: "%s | Admin" }, robots: { index: false } };

/** A community's own admin panel: wider than the feed, with its own tabs. */
export default function AdminLayout({ children }: { children: React.ReactNode }) {
  return (
    <div className="mx-auto w-full max-w-[1040px] px-4 pb-16 sm:px-6">
      <header className="flex h-16 items-center justify-between gap-4">
        <span className="flex min-w-0 items-center gap-3">
          <BrandLogo size={30} />
          <span className="rounded-full bg-ink/[0.07] px-2.5 py-0.5 text-[0.8125rem] font-semibold text-ink-2">Admin</span>
        </span>
        <Link href="/home" className="inline-flex shrink-0 items-center gap-2 text-[0.9375rem] font-semibold text-ink-2 hover:text-ink">
          <ArrowLeft size={16} aria-hidden="true" /> Back to the feed
        </Link>
      </header>
      <div className="mb-6 border-b border-line">
        <Suspense fallback={<div className="h-[46px]" />}>
          <AdminTabs />
        </Suspense>
      </div>
      {children}
    </div>
  );
}
