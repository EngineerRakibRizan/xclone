import "@fontsource/anton";
import Link from "next/link";
import { BrandLogo } from "@/components/brand";
import { count } from "@/lib/format";
import { EXAMPLE, Foot, POSTER, SamplePost, Surface, TOPICS, WRAP, type TemplateProps } from "./shared";

/** Match-day energy: poster type, a slanted colour band, a scoreboard. */
export function Stadium({ network }: TemplateProps) {
  return (
    <Surface dark style={{ ["--bg" as string]: "#0b0c10" }} className="overflow-hidden">
      <div className={WRAP}>
        <header className="flex h-16 items-center justify-between">
          <BrandLogo size={32} />
          <Link href="/login" className="font-bold uppercase tracking-wide text-ink hover:text-accent">
            Sign in
          </Link>
        </header>
      </div>

      <main>
        <section className="relative">
          <div aria-hidden="true" className="absolute inset-x-[-10%] top-[38%] h-[46%] -skew-y-6 bg-accent" />
          <div className={`${WRAP} relative grid grid-cols-1 items-center gap-10 py-12 lg:grid-cols-[1.25fr_1fr] lg:py-20`}>
            <div>
              <h1 style={POSTER} className="text-balance text-[3.25rem] uppercase leading-[0.92] sm:text-[5.5rem] lg:text-[6.5rem]">
                {network.headline}
              </h1>
              <p className="mt-6 max-w-[46ch] text-lg font-medium text-ink">{network.intro}</p>
              <div className="mt-8 flex flex-wrap gap-3">
                <Link href="/signup" style={POSTER} className="inline-flex h-14 -skew-x-6 items-center bg-white px-8 text-[1.35rem] uppercase text-[#0b0c10] transition-transform hover:scale-[1.03]">
                  Create account
                </Link>
                <Link href="/login" style={POSTER} className="inline-flex h-14 -skew-x-6 items-center border-2 border-white px-8 text-[1.35rem] uppercase text-white transition-colors hover:bg-white/10">
                  Sign in
                </Link>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div className="bg-[#16181f] p-5">
                <p style={POSTER} className="text-[3.5rem] leading-none tabular-nums">{count(network.people_count)}</p>
                <p className="mt-1 font-bold uppercase tracking-wide text-ink-2">{network.people_count === 1 ? "Member" : "Members"}</p>
              </div>
              <div className="bg-[#16181f] p-5">
                <p style={POSTER} className="text-[3.5rem] leading-none tabular-nums text-ai">{count(network.ai_accounts_count)}</p>
                <p className="mt-1 font-bold uppercase tracking-wide text-ink-2">AI accounts, labelled</p>
              </div>
              <div className="col-span-2 bg-[#16181f] p-5">
                <SamplePost post={EXAMPLE[2]} />
              </div>
            </div>
          </div>
        </section>

        <div className="border-y border-line py-3" aria-hidden="true">
          <div className="ticker flex w-max gap-10 whitespace-nowrap">
            {[...TOPICS, ...TOPICS].map((topic, index) => (
              <span key={index} style={POSTER} className="text-[1.5rem] uppercase text-ink-3">
                {topic}
              </span>
            ))}
          </div>
        </div>
      </main>

      <div className={WRAP}>
        <Foot />
      </div>
    </Surface>
  );
}
