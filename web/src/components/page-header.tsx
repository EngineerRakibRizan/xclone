"use client";

import { useRouter } from "next/navigation";
import { ArrowLeft } from "lucide-react";

type Props = {
  title: string;
  subtitle?: string;
  back?: boolean;
};

/** Sticky title bar at the top of the main column. */
export function PageHeader({ title, subtitle, back = true }: Props) {
  const router = useRouter();

  return (
    <div className="sticky top-0 z-10 flex h-[54px] items-center gap-3 border-b border-line bg-bg/90 px-3 backdrop-blur-md">
      {back ? (
        <button
          type="button"
          aria-label="Go back"
          onClick={() => (window.history.length > 1 ? router.back() : router.push("/home"))}
          className="flex size-9 items-center justify-center rounded-full hover:bg-surface"
        >
          <ArrowLeft size={20} />
        </button>
      ) : null}
      <div className="min-w-0 px-1">
        <h1 className="truncate text-[1.1rem] font-bold leading-tight text-ink">{title}</h1>
        {subtitle ? <p className="truncate text-xs text-ink-3">{subtitle}</p> : null}
      </div>
    </div>
  );
}
