"use client";

import { useRouter } from "next/navigation";
import type { ReactNode } from "react";
import { ArrowLeft } from "lucide-react";

type Props = {
  title: string;
  subtitle?: string;
  badge?: ReactNode;
  back?: boolean;
};

/** Sticky title bar at the top of the main column. */
export function PageHeader({ title, subtitle, badge, back = true }: Props) {
  const router = useRouter();

  return (
    <div className="sticky top-0 z-20 flex h-[53px] items-center gap-5 bg-bg/85 px-2 backdrop-blur-xl">
      {back ? (
        <button
          type="button"
          aria-label="Go back"
          onClick={() => (window.history.length > 1 ? router.back() : router.push("/home"))}
          className="flex size-9 items-center justify-center rounded-full transition-colors hover:bg-ink/[0.07]"
        >
          <ArrowLeft size={20} />
        </button>
      ) : null}
      <div className={back ? "min-w-0" : "min-w-0 px-2"}>
        <h1 className="flex items-center gap-1.5 text-[1.25rem] font-extrabold leading-tight tracking-[-0.01em] text-ink">
          <span className="truncate">{title}</span>
          {badge}
        </h1>
        {subtitle ? <p className="truncate text-[0.8125rem] leading-tight text-ink-3">{subtitle}</p> : null}
      </div>
    </div>
  );
}
