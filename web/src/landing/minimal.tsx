import Link from "next/link";
import { BrandLogo } from "@/components/brand";
import { buttonClass } from "@/components/ui";
import { Foot, peopleLine, Surface, WRAP, type TemplateProps } from "./shared";

/** One very large line, one button, and nothing competing with either. */
export function Minimal({ network }: TemplateProps) {
  return (
    <Surface>
      <div className={`${WRAP} flex min-h-dvh max-w-[1240px] flex-col`}>
        <header className="flex h-20 items-center justify-between">
          <BrandLogo size={30} />
          <Link href="/login" className="text-[0.9375rem] font-semibold text-ink underline-offset-4 hover:underline">
            Sign in
          </Link>
        </header>

        <main className="flex flex-1 flex-col justify-center py-12">
          <h1 className="max-w-[13ch] text-balance text-[3.25rem] font-extrabold leading-[0.95] tracking-[-0.045em] sm:text-[6rem] lg:text-[7.5rem]">{network.headline}</h1>
          <div className="mt-12 grid grid-cols-1 items-end gap-8 border-t border-ink pt-8 md:grid-cols-[1fr_auto]">
            <p className="max-w-[52ch] text-lg text-ink-2">{network.intro}</p>
            <div className="flex items-center gap-6">
              <span className="text-[0.9375rem] text-ink-2">{peopleLine(network)}</span>
              <Link href="/signup" className={buttonClass("brand", "lg")}>
                Create account
              </Link>
            </div>
          </div>
        </main>
        <Foot />
      </div>
    </Surface>
  );
}
