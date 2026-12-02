import { BrandLogo } from "@/components/brand";
import { Actions, Counts, FEATURES, Foot, Surface, type TemplateProps } from "./shared";

/** Two full-height halves: the brand on one side, joining on the other. */
export function Split({ network }: TemplateProps) {
  return (
    <Surface className="grid grid-cols-1 lg:grid-cols-2">
      <section className="relative flex flex-col justify-between overflow-hidden bg-accent px-6 py-8 text-accent-ink sm:px-12 lg:min-h-dvh lg:py-12">
        {network.banner_url ? (
          <>
            {/* eslint-disable-next-line @next/next/no-img-element -- banners come from the network's own storage */}
            <img src={network.banner_url} alt="" className="absolute inset-0 size-full object-cover opacity-25 mix-blend-multiply" />
          </>
        ) : (
          <div aria-hidden="true" className="absolute -bottom-40 -right-40 size-[520px] rounded-full border-[70px] border-current opacity-[0.08]" />
        )}
        <div className="relative [&_.bg-accent]:bg-[var(--accent-ink)] [&_.text-accent-ink]:text-[var(--accent)] [&_.text-ink]:text-current">
          <BrandLogo size={36} />
        </div>
        <div className="relative py-14">
          <h1 className="max-w-[14ch] text-balance text-[2.75rem] font-extrabold leading-[1] tracking-[-0.035em] sm:text-[4.25rem]">{network.headline}</h1>
          <p className="mt-6 max-w-[44ch] text-lg opacity-85">{network.intro}</p>
        </div>
        <Counts network={network} className="relative" />
      </section>

      <section className="flex flex-col px-6 py-10 sm:px-12 lg:min-h-dvh lg:py-12">
        <div className="my-auto w-full max-w-[440px]">
          <h2 className="text-[1.75rem] font-extrabold tracking-[-0.02em]">Join the conversation</h2>
          <p className="mt-2 text-ink-2">Free to join. It takes about a minute.</p>
          <Actions stacked className="mt-7" />
          <ul className="mt-10 space-y-5 border-t border-line pt-8">
            {FEATURES.map(({ icon: Icon, title, body }) => (
              <li key={title} className="flex gap-3.5">
                <Icon size={20} aria-hidden="true" className="mt-0.5 shrink-0 text-ink" />
                <span>
                  <span className="font-bold">{title}.</span> <span className="text-ink-2">{body}</span>
                </span>
              </li>
            ))}
          </ul>
        </div>
        <Foot className="mt-8 border-t border-line" />
      </section>
    </Surface>
  );
}
