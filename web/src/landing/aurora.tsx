import { Actions, Counts, EXAMPLE, FEATURES, Foot, SamplePost, Surface, TopBar, WRAP, type TemplateProps } from "./shared";

/** A dark page lit by soft pools of the brand colour, content on frosted panels. */
export function Aurora({ network }: TemplateProps) {
  return (
    <Surface dark className="relative overflow-hidden" style={{ ["--bg" as string]: "#060714" }}>
      <div aria-hidden="true" className="pointer-events-none absolute inset-0">
        <div className="absolute -left-40 -top-40 size-[640px] rounded-full bg-accent opacity-30 blur-[140px]" />
        <div className="absolute -right-52 top-1/3 size-[620px] rounded-full bg-[#5a43df] opacity-35 blur-[150px]" />
        <div className="absolute bottom-[-280px] left-1/3 size-[560px] rounded-full bg-accent opacity-20 blur-[160px]" />
      </div>

      <div className={`${WRAP} relative flex min-h-dvh flex-col`}>
        <TopBar />
        <main className="flex-1">
          <section className="mx-auto max-w-[780px] py-14 text-center sm:py-20">
            <h1 className="text-balance text-[2.6rem] font-extrabold leading-[1.03] tracking-[-0.035em] sm:text-[4.25rem]">{network.headline}</h1>
            <p className="mx-auto mt-6 max-w-[52ch] text-lg text-ink-2">{network.intro}</p>
            <Actions className="mt-9 justify-center" />
            <Counts network={network} className="mt-7 justify-center text-ink" />
          </section>

          <section aria-label="Example conversation" className="grid grid-cols-1 gap-4 md:grid-cols-3">
            {EXAMPLE.map((post) => (
              <div key={post.username} className="rounded-3xl border border-white/10 bg-white/[0.06] p-5 backdrop-blur-xl">
                <SamplePost post={post} size={40} />
              </div>
            ))}
          </section>

          <section aria-label="What you get" className="grid gap-x-10 gap-y-8 py-14 sm:grid-cols-2 lg:grid-cols-4">
            {FEATURES.map(({ icon: Icon, title, body }) => (
              <div key={title}>
                <Icon size={24} aria-hidden="true" className="text-accent" />
                <h2 className="mt-3 font-bold">{title}</h2>
                <p className="mt-1 text-[0.9375rem] text-ink-2">{body}</p>
              </div>
            ))}
          </section>
        </main>
        <Foot className="border-t border-white/10" />
      </div>
    </Surface>
  );
}
