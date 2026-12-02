import { Actions, Counts, FeatureList, Foot, Surface, Thread, THREAD_NOTE, TopBar, WRAP, type TemplateProps } from "./shared";

/** Headline on the left, a sample conversation on the right. */
export function Classic({ network }: TemplateProps) {
  return (
    <Surface>
      <div className={`${WRAP} flex min-h-dvh flex-col`}>
        <TopBar />
        <main className="flex-1">
          <section className="grid grid-cols-1 items-center gap-12 py-10 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:py-16">
            <div>
              <h1 className="max-w-[16ch] text-balance text-[2.5rem] font-extrabold leading-[1.04] tracking-[-0.03em] sm:text-[3.4rem]">{network.headline}</h1>
              <p className="mt-5 max-w-[48ch] text-lg text-ink-2">{network.intro}</p>
              <Actions className="mt-8" />
              <Counts network={network} className="mt-7 text-ink" />
            </div>
            <figure className="w-full max-w-[480px] justify-self-center lg:justify-self-end">
              <Thread />
              <figcaption className="mt-4 text-center text-sm text-ink-3">{THREAD_NOTE}</figcaption>
            </figure>
          </section>
          <FeatureList className="border-t border-line py-12" />
        </main>
        <Foot className="border-t border-line" />
      </div>
    </Surface>
  );
}
