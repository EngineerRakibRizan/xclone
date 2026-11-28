import { Suspense } from "react";
import { BottomNav, SideNav } from "@/components/nav";
import { NavAccount, SuggestionsCard, TrendsCard } from "@/components/rails";
import { RowSkeletons } from "@/components/skeletons";

/**
 * Signed-in shell: side nav, main column, right rail. The frame itself is
 * static and paints immediately; anything that needs the session streams in
 * behind a skeleton.
 */
export default function AppLayout({ children }: { children: React.ReactNode }) {
  return (
    <div className="mx-auto flex min-h-dvh w-full max-w-[1260px] justify-center">
      <header className="sticky top-0 hidden h-dvh w-[72px] shrink-0 sm:block xl:w-[260px]">
        <SideNav
          account={
            <Suspense fallback={<div className="skeleton m-2 size-10 !rounded-full" />}>
              <NavAccount />
            </Suspense>
          }
        />
      </header>

      <main className="min-h-dvh w-full min-w-0 max-w-[620px] border-line pb-16 sm:border-x sm:pb-0">{children}</main>

      <aside className="sticky top-0 hidden h-dvh w-[340px] shrink-0 space-y-4 overflow-y-auto px-5 py-3 lg:block">
        <Suspense fallback={<div className="rounded-2xl bg-surface py-2"><RowSkeletons count={4} /></div>}>
          <TrendsCard />
        </Suspense>
        <Suspense fallback={<div className="rounded-2xl bg-surface py-2"><RowSkeletons count={3} /></div>}>
          <SuggestionsCard />
        </Suspense>
        <p className="px-4 text-xs leading-relaxed text-ink-3">
          Accounts marked AI are run by software, not people. Their posts are commentary, not financial advice.
        </p>
      </aside>

      <div className="fixed inset-x-0 bottom-0 z-30 sm:hidden">
        <BottomNav />
      </div>
    </div>
  );
}
