import { Suspense, type ReactNode } from "react";
import Link from "next/link";
import { BrandLogo } from "./brand";

/** Frame for the Terms and Privacy pages. */
export function LegalPage({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="mx-auto w-full max-w-[680px] px-5 pb-16 sm:px-8">
      <header className="flex h-16 items-center">
        <Link href="/" aria-label="Start page">
          <BrandLogo />
        </Link>
      </header>
      <main className="pt-8">
        <h1 className="text-[2rem] font-extrabold leading-tight tracking-[-0.02em] text-ink">{title}</h1>
        <Suspense fallback={<div className="skeleton mt-8 h-64" />}>
          <div className="mt-6 space-y-7 text-[1.0625rem] leading-relaxed text-ink-2 [&_h2]:mb-1.5 [&_h2]:text-[1.125rem] [&_h2]:font-bold [&_h2]:text-ink [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5">
            {children}
          </div>
        </Suspense>
      </main>
    </div>
  );
}

/** A network's own wording: plain text, with a blank line between paragraphs. */
export function CustomText({ text }: { text: string }) {
  return (
    <>
      {text.split(/\n\s*\n/).map((paragraph, index) => (
        <p key={index} className="whitespace-pre-line">
          {paragraph.trim()}
        </p>
      ))}
    </>
  );
}
