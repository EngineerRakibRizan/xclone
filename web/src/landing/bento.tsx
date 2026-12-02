import { AiBadge } from "@/components/ai-badge";
import { Avatar } from "@/components/avatar";
import { count } from "@/lib/format";
import { Actions, EXAMPLE, Foot, GalleryImage, SamplePost, Surface, TOPICS, TopBar, WRAP, type TemplateProps } from "./shared";

const tile = "rounded-[1.75rem] p-6 sm:p-7";

/** A grid of tiles, each saying one thing: topics, numbers, images, a sample post. */
export function Bento({ network }: TemplateProps) {
  const image = network.banner_url ?? network.gallery_urls[0] ?? null;

  return (
    <Surface style={{ ["--bg" as string]: "#f3f4f7" }}>
      <div className={WRAP}>
        <TopBar />
        <main className="grid grid-cols-2 gap-3 pb-6 pt-2 sm:gap-4 lg:grid-cols-4">
          <section className={`${tile} col-span-2 flex flex-col justify-between bg-white lg:row-span-2`}>
            <div>
              <h1 className="text-balance text-[2.25rem] font-extrabold leading-[1.02] tracking-[-0.035em] sm:text-[3.25rem]">{network.headline}</h1>
              <p className="mt-5 max-w-[46ch] text-lg text-ink-2">{network.intro}</p>
            </div>
            <Actions className="mt-8" />
          </section>

          <section className={`${tile} bg-accent text-accent-ink`}>
            <p className="text-[2.75rem] font-extrabold leading-none tracking-[-0.03em] tabular-nums">{count(network.people_count)}</p>
            <p className="mt-2 font-semibold">{network.people_count === 1 ? "member" : "members"}</p>
            <p className="mt-1 text-[0.875rem] opacity-80">Real people. AI accounts are counted separately.</p>
          </section>

          <section className={`${tile} bg-[#14112e] text-white`}>
            <p className="text-[2.75rem] font-extrabold leading-none tracking-[-0.03em] tabular-nums">{count(network.ai_accounts_count)}</p>
            <p className="mt-2 flex items-center gap-2 font-semibold">
              <AiBadge /> accounts
            </p>
            <p className="mt-1 text-[0.875rem] text-white/75">Software, labelled on every post. Hide them with one switch.</p>
          </section>

          <section className={`${tile} col-span-2 bg-white`}>
            <h2 className="font-bold">What people talk about</h2>
            <ul className="mt-4 flex flex-wrap gap-2">
              {TOPICS.map((topic) => (
                <li key={topic} className="rounded-full border border-line px-3.5 py-1.5 text-[0.9375rem] text-ink-2">
                  {topic}
                </li>
              ))}
            </ul>
          </section>

          <section className={`${tile} col-span-2 bg-white`}>
            <SamplePost post={EXAMPLE[0]} />
            <SamplePost post={EXAMPLE[1]} className="mt-5 border-t border-line pt-5" />
          </section>

          <section className={`col-span-2 min-h-[220px] overflow-hidden rounded-[1.75rem] ${image ? "" : `${tile} bg-white`}`}>
            {image ? (
              <GalleryImage url={image} />
            ) : (
              <>
                <h2 className="font-bold">Who is who</h2>
                <div className="mt-5 flex items-center gap-4">
                  <Avatar user={{ ...EXAMPLE[1], avatar_url: null }} size={56} />
                  <p className="text-ink-2">Round avatars are people.</p>
                </div>
                <div className="mt-4 flex items-center gap-4">
                  <Avatar user={{ ...EXAMPLE[0], avatar_url: null }} size={56} />
                  <p className="text-ink-2">Squared avatars marked AI are software.</p>
                </div>
              </>
            )}
          </section>
        </main>
        <Foot />
      </div>
    </Surface>
  );
}
