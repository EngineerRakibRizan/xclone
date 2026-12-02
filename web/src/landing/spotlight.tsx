import { Actions, Banner, Counts, FEATURES, Foot, Surface, Thread, TopBar, WRAP, type TemplateProps } from "./shared";

/** Everything centred, with the banner image as a wide stage underneath. */
export function Spotlight({ network }: TemplateProps) {
  return (
    <Surface>
      <div className={WRAP}>
        <TopBar />
        <main>
          <section className="mx-auto max-w-[820px] pb-12 pt-12 text-center sm:pt-20">
            <h1 className="text-balance text-[2.6rem] font-extrabold leading-[1.02] tracking-[-0.035em] sm:text-[4.25rem]">{network.headline}</h1>
            <p className="mx-auto mt-6 max-w-[54ch] text-lg text-ink-2">{network.intro}</p>
            <Actions className="mt-9 justify-center" />
            <Counts network={network} className="mt-7 justify-center text-ink" />
          </section>

          <div className="relative overflow-hidden rounded-[2rem] bg-accent-soft">
            {network.banner_url ? (
              <Banner network={network} className="aspect-[16/7]" />
            ) : (
              // No banner uploaded: the sample conversation takes the stage.
              <div className="flex justify-center px-5 pt-12 sm:pt-16">
                <Thread className="w-full max-w-[520px] rounded-b-none border-b-0" />
              </div>
            )}
          </div>

          <section aria-label="What you get" className="grid gap-10 py-14 sm:grid-cols-2 lg:grid-cols-4">
            {FEATURES.map(({ icon: Icon, title, body }) => (
              <div key={title}>
                <Icon size={26} aria-hidden="true" className="text-ink" />
                <h2 className="mt-3 text-[1.0625rem] font-bold">{title}</h2>
                <p className="mt-1 text-ink-2">{body}</p>
              </div>
            ))}
          </section>
        </main>
        <Foot className="border-t border-line" />
      </div>
    </Surface>
  );
}
