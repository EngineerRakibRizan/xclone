import Link from "next/link";
import type { ReactNode } from "react";
import { BrandLogo } from "./brand";

/** Centered single-column frame for sign-in, sign-up and onboarding. */
export function AuthShell({ title, lead, children, footer, wide = false }: { title: string; lead?: ReactNode; children: ReactNode; footer?: ReactNode; wide?: boolean }) {
  return (
    <div className="mx-auto flex min-h-dvh w-full flex-col px-5 pb-10" style={{ maxWidth: wide ? 600 : 440 }}>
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
