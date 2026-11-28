import type { ReactNode } from "react";
import { Logo } from "./logo";

/** A plain full-page message: what happened, and what to do next. */
export function StatusScreen({ mark, title, children, action }: { mark: ReactNode; title: string; children: ReactNode; action?: ReactNode }) {
  return (
    <div className="mx-auto flex min-h-dvh max-w-md flex-col items-start justify-center px-6">
      {mark}
      <h1 className="mt-8 text-3xl font-extrabold tracking-tight text-ink">{title}</h1>
      <p className="mt-2 text-ink-2">{children}</p>
      {action ? <div className="mt-6">{action}</div> : null}
    </div>
  );
}

export function NetworkProblem({ state }: { state: "missing" | "suspended" }) {
  return state === "missing" ? (
    <StatusScreen mark={<Logo />} title="There is no community at this address">
      Check the address for typing mistakes, or ask the business for its current link.
    </StatusScreen>
  ) : (
    <StatusScreen mark={<Logo />} title="This community is unavailable right now">
      It has been paused. Your account and posts are kept. Please try again later, or contact the business that runs it.
    </StatusScreen>
  );
}
