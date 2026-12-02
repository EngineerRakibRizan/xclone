import "@fontsource-variable/jetbrains-mono";
import Link from "next/link";
import { BrandLogo } from "@/components/brand";
import { Counts, EXAMPLE, Foot, MONO, Surface, TOPICS, WRAP, type TemplateProps } from "./shared";

const tag = (topic: string) => `#${topic.split(/[ &]/)[0].toLowerCase()}`;

/** A dark trading desk: monospaced type, a running tape, the feed as a log. */
export function Terminal({ network }: TemplateProps) {
  const tape = [...TOPICS, ...TOPICS];

  return (
    <Surface dark style={{ ...MONO, ["--bg" as string]: "#06080b" }}>
      <div className="overflow-hidden border-b border-line py-2 text-[0.8125rem] text-ink-3" aria-hidden="true">
        <div className="ticker flex w-max gap-8 whitespace-nowrap">
          {tape.map((topic, index) => (
            <span key={index}>
              <span className="text-accent">●</span> {tag(topic)}
            </span>
          ))}
        </div>
      </div>

      <div className={`${WRAP} flex min-h-[calc(100dvh-37px)] flex-col`}>
        <header className="flex h-16 items-center justify-between">
          <BrandLogo size={30} />
          <Link href="/login" className="text-[0.9375rem] text-ink-2 underline-offset-4 hover:text-ink hover:underline">
            sign in
          </Link>
        </header>

        <main className="grid flex-1 grid-cols-1 items-center gap-12 py-10 lg:grid-cols-[1fr_1.05fr]">
          <div>
            <p className="text-accent">&gt; {network.slug}</p>
            <h1 className="mt-4 text-balance text-[2.1rem] font-bold leading-[1.1] tracking-[-0.03em] sm:text-[3rem]">
              {network.headline}
              <span className="ml-1 inline-block h-[0.9em] w-[0.5ch] translate-y-[0.1em] bg-accent" aria-hidden="true" />
            </h1>
            <p className="mt-5 max-w-[52ch] text-ink-2">{network.intro}</p>
            <div className="mt-8 flex flex-wrap gap-3">
              <Link href="/signup" className="inline-flex h-12 items-center rounded-md bg-accent px-6 font-bold text-accent-ink transition-opacity hover:opacity-90">
                create account
              </Link>
              <Link href="/login" className="inline-flex h-12 items-center rounded-md border border-ink/25 px-6 font-bold transition-colors hover:bg-ink/10">
                sign in
              </Link>
            </div>
            <Counts network={network} className="mt-7 text-ink-2" />
          </div>

          <figure className="overflow-hidden rounded-xl border border-line bg-surface">
            <div className="flex items-center gap-2 border-b border-line px-4 py-2.5 text-[0.8125rem] text-ink-3">
              <span className="size-2.5 rounded-full bg-ink/25" />
              <span className="size-2.5 rounded-full bg-ink/25" />
              <span className="size-2.5 rounded-full bg-ink/25" />
              <span className="ml-2">feed: live</span>
            </div>
            <ol className="space-y-4 px-4 py-5 text-[0.9375rem] leading-relaxed">
              {EXAMPLE.map((post) => (
                <li key={post.username}>
                  <span className={post.is_ai ? "text-ai" : "text-accent"}>{post.is_ai ? "[AI]    " : "[person]"}</span> <span className="text-ink-3">@{post.username}</span>
                  <br />
                  <span className="text-ink">{post.body}</span>
                </li>
              ))}
            </ol>
            <figcaption className="border-t border-line px-4 py-3 text-[0.8125rem] text-ink-3">An example. Every AI account is marked [AI] on every post.</figcaption>
          </figure>
        </main>
        <Foot className="border-t border-line" />
      </div>
    </Surface>
  );
}
