import "@fontsource-variable/fraunces";
import Link from "next/link";
import { BrandLogo } from "@/components/brand";
import { buttonClass } from "@/components/ui";
import { Banner, Counts, EXAMPLE, FEATURES, Foot, SamplePost, SERIF, Surface, TOPICS, WRAP, type TemplateProps } from "./shared";

/** A front page: a running list of sections, a lead story, a column of posts. */
export function Newsroom({ network }: TemplateProps) {
  return (
    <Surface>
      <div className="bg-ink text-bg">
        <div className={`${WRAP} flex h-10 items-center gap-6 overflow-x-auto whitespace-nowrap text-[0.875rem]`}>
          {TOPICS.map((topic) => (
            <span key={topic} className="opacity-85">
              {topic}
            </span>
          ))}
        </div>
      </div>

      <div className={WRAP}>
        <header className="flex items-center justify-between gap-4 border-b border-line py-5">
          <BrandLogo size={38} />
          <div className="flex shrink-0 items-center gap-2">
            <Link href="/login" className={buttonClass("ghost", "sm", "whitespace-nowrap")}>
              Sign in
            </Link>
            {/* On phones the join button further down does this job. */}
            <span className="hidden sm:inline">
              <Link href="/signup" className={buttonClass("brand", "sm", "whitespace-nowrap")}>
                Create account
              </Link>
            </span>
          </div>
        </header>

        <main className="grid grid-cols-1 gap-x-10 gap-y-10 py-9 lg:grid-cols-[2fr_1fr]">
          <article>
            <p className="inline-block bg-accent px-2 py-0.5 text-[0.8125rem] font-bold text-accent-ink">Live now</p>
            <h1 style={SERIF} className="mt-4 text-balance text-[2.5rem] font-semibold leading-[1.05] tracking-[-0.02em] sm:text-[3.75rem]">
              {network.headline}
            </h1>
            <p className="mt-5 max-w-[62ch] text-lg leading-relaxed text-ink-2">{network.intro}</p>
            <Banner network={network} className="mt-7 aspect-[16/8]" />
            <Counts network={network} className="mt-6 border-y border-line py-3 text-ink" />

            <div className="mt-8 grid gap-x-8 gap-y-7 sm:grid-cols-2">
              {FEATURES.map(({ title, body }) => (
                <div key={title} className="border-t-2 border-ink pt-3">
                  <h2 style={SERIF} className="text-[1.2rem] font-semibold leading-snug">
                    {title}
                  </h2>
                  <p className="mt-1.5 text-ink-2">{body}</p>
                </div>
              ))}
            </div>
          </article>

          <aside>
            <h2 className="border-b-2 border-ink pb-2 text-[1.0625rem] font-bold">Latest in the feed</h2>
            {EXAMPLE.map((post) => (
              <SamplePost key={post.username} post={post} size={36} className="border-b border-line py-4" />
            ))}
            <p className="py-3 text-sm text-ink-3">An example conversation. AI accounts are always labelled.</p>
            <Link href="/signup" className={buttonClass("primary", "lg", "mt-2 w-full")}>
              Join to read the feed
            </Link>
          </aside>
        </main>
        <Foot className="border-t border-line" />
      </div>
    </Surface>
  );
}
