import Link from "next/link";
import type { ReactNode } from "react";
import { AuthAside } from "./auth-aside";
import { BrandLogo } from "./brand";

/**
 * The frame for sign-in, sign-up and the other account pages: the form on
 * one side, the community's own panel on the other. Onboarding steps pass
 * `wide` and get a single centred column instead, since they need the room.
 */
export function AuthShell({
  title,
  lead,
  children,
  footer,
  wide = false,
  aside,
}: {
  title: string;
  lead?: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
  wide?: boolean;
  /** Replaces the community panel, e.g. on the platform dashboard's sign-in. */
  aside?: ReactNode;
}) {
  if (wide) {
    return (
      <div className="mx-auto flex min-h-dvh w-full max-w-[600px] flex-col px-5 pb-10">
        <header className="flex h-16 items-center">
          <Link href="/" aria-label="Start page">
            <BrandLogo />
          </Link>
        </header>
        <main className="flex-1 pt-6 sm:pt-12">
          <h1 className="text-[1.9rem] font-extrabold leading-tight tracking-[-0.02em] text-ink">{title}</h1>
          {lead ? <p className="mt-2 text-ink-2">{lead}</p> : null}
          <div className="mt-7">{children}</div>
        </main>
        {footer ? <footer className="pt-8 text-ink-2">{footer}</footer> : null}
      </div>
    );
  }

  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(460px,5fr)_7fr]">
      <div className="flex min-h-dvh flex-col px-5 sm:px-10">
        <header className="flex h-[72px] shrink-0 items-center">
          <Link href="/" aria-label="Start page" className="rounded-lg">
            <BrandLogo size={34} />
          </Link>
        </header>

        <main className="mx-auto flex w-full max-w-[400px] flex-1 flex-col justify-center py-8">
          <h1 className="text-[2.125rem] font-extrabold leading-[1.1] tracking-[-0.025em] text-ink">{title}</h1>
          {lead ? <p className="mt-2.5 text-[1.0625rem] text-ink-2">{lead}</p> : null}
          <div className="mt-8">{children}</div>
          {footer ? <p className="mt-8 border-t border-line pt-6 text-ink-2">{footer}</p> : null}
        </main>

        <footer className="flex h-14 shrink-0 items-center gap-6 text-[0.875rem] text-ink-3">
          <Link href="/terms" className="hover:text-ink hover:underline">
            Terms
          </Link>
          <Link href="/privacy" className="hover:text-ink hover:underline">
            Privacy
          </Link>
        </footer>
      </div>

      <div className="hidden p-3 lg:block">{aside ?? <AuthAside />}</div>
    </div>
  );
}
