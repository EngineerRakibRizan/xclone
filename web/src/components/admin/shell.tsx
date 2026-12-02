import type { ReactNode } from "react";

/**
 * The frame both dashboards share: a menu column, and the page on a tinted
 * background so its white panels stand out.
 */
export function DashShell({ brand, nav, children }: { brand: ReactNode; nav: ReactNode; children: ReactNode }) {
  return (
    <div className="dash flex min-h-dvh flex-col bg-surface md:flex-row">
      <aside className="z-10 shrink-0 border-b border-line bg-bg px-3 pb-2 pt-3 md:sticky md:top-0 md:flex md:h-dvh md:w-[252px] md:flex-col md:border-b-0 md:border-r md:px-4 md:py-5">
        <div className="mb-3 flex min-h-9 items-center gap-2.5 px-2 md:mb-6">{brand}</div>
        <div className="min-h-0 md:flex-1">{nav}</div>
      </aside>
      <main className="min-w-0 flex-1 px-4 pb-16 pt-5 md:px-8 md:pt-8">
        <div className="mx-auto w-full max-w-[1180px]">{children}</div>
      </main>
    </div>
  );
}
