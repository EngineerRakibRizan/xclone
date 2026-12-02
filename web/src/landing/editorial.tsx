import "@fontsource-variable/fraunces";
import { BrandLogo } from "@/components/brand";
import { Actions, Banner, Counts, EXAMPLE, FEATURES, Foot, SamplePost, SERIF, Surface, WRAP, type TemplateProps } from "./shared";

/** A magazine opening spread: serif headline, a lead paragraph, a side column. */
export function Editorial({ network }: TemplateProps) {
  return (
    <Surface style={{ ["--bg" as string]: "#fbfaf7", ["--line" as string]: "#dedad0" }}>
      <div className={WRAP}>
        <header className="flex flex-col items-center gap-3 border-b-2 border-ink py-6 text-center">
          <BrandLogo size={36} />
        </header>

        <main className="grid grid-cols-1 gap-x-14 gap-y-10 py-10 lg:grid-cols-[1.6fr_1fr] lg:py-14">
          <article>
            <h1 style={SERIF} className="text-balance text-[2.75rem] font-semibold leading-[1.02] tracking-[-0.02em] sm:text-[4.5rem]">
              {network.headline}
            </h1>
            <p style={SERIF} className="mt-7 max-w-[60ch] text-[1.3rem] leading-[1.55] text-ink-2 first-letter:float-left first-letter:mr-2 first-letter:text-[3.6rem] first-letter:font-semibold first-letter:leading-[0.85] first-letter:text-ink">
              {network.intro}
            </p>
            <Actions tone="ink" className="mt-9" />
            <Counts network={network} className="mt-6 text-ink" />
            <Banner network={network} className="mt-10 aspect-[16/8] rounded-sm" />
          </article>

          <aside className="lg:border-l lg:border-line lg:pl-10">
            <h2 style={SERIF} className="border-b border-line pb-3 text-[1.35rem] font-semibold">
              From the feed
            </h2>
            {EXAMPLE.map((post) => (
              <SamplePost key={post.username} post={post} size={40} className="border-b border-line py-5" />
            ))}
            <p className="pt-4 text-sm text-ink-3">An example conversation. Accounts marked AI are software and always say so.</p>
          </aside>
        </main>

        <section aria-label="What you get" className="grid gap-x-10 gap-y-8 border-t-2 border-ink py-10 sm:grid-cols-2 lg:grid-cols-4">
          {FEATURES.map(({ title, body }) => (
            <div key={title}>
              <h2 style={SERIF} className="text-[1.25rem] font-semibold leading-snug">
                {title}
              </h2>
              <p className="mt-2 text-ink-2">{body}</p>
            </div>
          ))}
        </section>
        <Foot className="border-t border-line" />
      </div>
    </Surface>
  );
}
