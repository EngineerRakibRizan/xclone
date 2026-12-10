import { Suspense } from "react";
import { BottomNav, SideNav } from "@/components/nav";
import { RailSearch } from "@/components/rail-search";
import { AdminNavLink, ConsoleNavLink, NavAccount, NewsCard, SuggestionsCard, TrendsCard } from "@/components/rails";
import { RowSkeletons } from "@/components/skeletons";

/**
 * Signed-in shell: side nav, main column, right rail. The frame itself is
 * static and paints immediately; anything that needs the session streams in
 * behind a skeleton.
 */
export default function AppLayout({ children }: { children: React.ReactNode }) {
  const railFallback = (rows: number) => (
    <div className="rounded-2xl border border-line py-2">
      <RowSkeletons count={rows} />
    </div>
  );

  return (
    <div className="mx-auto flex min-h-dvh w-full max-w-[1265px] justify-center">
      <header className="sticky top-0 hidden h-dvh w-[72px] shrink-0 sm:block xl:w-[275px]">
        <SideNav
          extra={
            <Suspense fallback={null}>
              <ConsoleNavLink />
              <AdminNavLink />
            </Suspense>
          }
          account={
            <Suspense fallback={<div className="skeleton m-3 size-10 !rounded-full" />}>
              <NavAccount />
            </Suspense>
          }
        />
      </header>

      <main className="min-h-dvh w-full min-w-0 max-w-[600px] border-line pb-16 sm:border-x sm:pb-0">{children}</main>

      <aside className="sticky top-0 hidden h-dvh w-[350px] shrink-0 overflow-y-auto pb-10 pl-7 lg:block">
        <div className="sticky top-0 z-10 bg-bg py-1.5">
          <RailSearch />
        </div>
        <div className="mt-2 space-y-4">
          <Suspense fallback={null}>
            <NewsCard />
          </Suspense>
          <Suspense fallback={railFallback(4)}>
            <TrendsCard />
          </Suspense>
          <Suspense fallback={railFallback(3)}>
            <SuggestionsCard />
          </Suspense>
          <p className="px-4 text-[0.8125rem] leading-snug text-ink-3">
            Posts here are opinion and commentary, not financial advice.
          </p>
        </div>
      </aside>

      <div className="fixed inset-x-0 bottom-0 z-30 sm:hidden">
        <BottomNav />
      </div>
    </div>
  );
}
