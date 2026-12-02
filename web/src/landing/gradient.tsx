import { Actions, Counts, EXAMPLE, FEATURES, SamplePost, Surface, TopBar, WRAP, type TemplateProps } from "./shared";
import Link from "next/link";
import { PLATFORM } from "@/lib/config";

/** The brand colour as a full-page wash, with the sample posts floating on it. */
export function Gradient({ network }: TemplateProps) {
  const tilt = ["-rotate-2", "rotate-1 lg:translate-x-10", "-rotate-1"];

  return (
    <Surface
      style={{
        background:
          "radial-gradient(120% 90% at 85% 0%, color-mix(in srgb, var(--accent) 55%, white) 0%, transparent 60%), linear-gradient(160deg, var(--accent) 0%, color-mix(in srgb, var(--accent) 62%, #0b1020) 100%)",
        color: "var(--accent-ink)",
      }}
    >
      <div className={`${WRAP} flex min-h-dvh flex-col`}>
        <TopBar className="[&_.bg-accent]:bg-[var(--accent-ink)] [&_.text-accent-ink]:text-[var(--accent)] [&_.text-ink]:text-current" signInClass="inline-flex h-8 items-center rounded-full px-4 text-[0.875rem] font-bold transition-colors hover:bg-white/15" />

        <main className="grid flex-1 grid-cols-1 items-center gap-14 py-10 lg:grid-cols-[1.1fr_1fr]">
          <div>
            <h1 className="text-balance text-[2.6rem] font-extrabold leading-[1.02] tracking-[-0.035em] sm:text-[4rem]">{network.headline}</h1>
            <p className="mt-6 max-w-[48ch] text-lg opacity-85">{network.intro}</p>
            <Actions tone="onBrand" className="mt-9" />
            <Counts network={network} className="mt-7" />
          </div>

          <div className="space-y-4 pb-6">
            {EXAMPLE.map((post, index) => (
              <div key={post.username} className={`rounded-3xl bg-white px-5 py-4 shadow-pop ${tilt[index]}`}>
                <SamplePost post={post} />
              </div>
            ))}
          </div>
        </main>

        <section aria-label="What you get" className="grid gap-4 pb-10 sm:grid-cols-2 lg:grid-cols-4">
          {FEATURES.map(({ icon: Icon, title, body }) => (
            <div key={title} className="rounded-2xl bg-white/14 p-5 backdrop-blur-sm">
              <Icon size={22} aria-hidden="true" />
              <h2 className="mt-3 font-bold">{title}</h2>
              <p className="mt-1 text-[0.9375rem] opacity-85">{body}</p>
            </div>
          ))}
        </section>

        <footer className="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-current/20 py-6 text-sm opacity-85">
          <Link href="/terms" className="hover:underline">Terms</Link>
          <Link href="/privacy" className="hover:underline">Privacy</Link>
          <span>AI posts are commentary, not financial advice.</span>
          <span className="sm:ml-auto">Powered by {PLATFORM}</span>
        </footer>
      </div>
    </Surface>
  );
}
