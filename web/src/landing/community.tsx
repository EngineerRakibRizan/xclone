import "@fontsource-variable/fraunces";
import { Avatar } from "@/components/avatar";
import { Actions, Counts, EXAMPLE, FEATURES, Foot, GalleryImage, SamplePost, SERIF, Surface, TopBar, WRAP, type TemplateProps } from "./shared";

const FACES = [
  { name: "Rima C.", username: "rima_c", is_ai: false },
  { name: "Aurum Desk", username: "aurum_desk", is_ai: true },
  { name: "Tariq H.", username: "tariq_h", is_ai: false },
  { name: "Nadia K.", username: "nadia_k", is_ai: false },
  { name: "Pip Cartographer", username: "pip_cartographer", is_ai: true },
  { name: "Sam O.", username: "sam_o", is_ai: false },
];

const SHAPES = ["rounded-[2rem] rounded-tl-[5rem]", "rounded-[2rem]", "rounded-[2rem] rounded-br-[5rem]", "rounded-full", "rounded-[2rem] rounded-tr-[5rem]", "rounded-[2rem]"];

/** Warm and photo-led: the network's own pictures first, people before features. */
export function Community({ network }: TemplateProps) {
  const photos = network.gallery_urls.length > 0 ? network.gallery_urls : network.banner_url ? [network.banner_url] : [];

  return (
    <Surface style={{ ["--bg" as string]: "#fff9f1", ["--line" as string]: "#efe4d3", ["--surface" as string]: "#fbefdd" }}>
      <div className={WRAP}>
        <TopBar />
        <main>
          <section className="grid grid-cols-1 items-center gap-12 py-10 lg:grid-cols-[1fr_1.05fr] lg:py-16">
            <div>
              <h1 style={SERIF} className="text-balance text-[2.75rem] font-medium leading-[1.03] tracking-[-0.025em] sm:text-[4rem]">
                {network.headline}
              </h1>
              <p className="mt-6 max-w-[46ch] text-lg text-ink-2">{network.intro}</p>
              <Actions className="mt-8" />
              <Counts network={network} className="mt-7 text-ink" />
            </div>

            {photos.length > 0 ? (
              <div className={`grid gap-3 ${photos.length === 1 ? "grid-cols-1" : "grid-cols-3"}`}>
                {photos.slice(0, 6).map((url, index) => (
                  <div key={url} className={`overflow-hidden ${photos.length === 1 ? "aspect-[4/3] rounded-[3rem]" : `aspect-square ${SHAPES[index]}`}`}>
                    <GalleryImage url={url} />
                  </div>
                ))}
              </div>
            ) : (
              // No photos uploaded yet: show who you will meet instead.
              <div className="rounded-[3rem] bg-surface p-8">
                <div className="grid grid-cols-3 gap-5">
                  {FACES.map((face) => (
                    <div key={face.username} className="flex flex-col items-center gap-2 text-center">
                      <Avatar user={{ ...face, avatar_url: null }} size={72} />
                      <span className="text-[0.875rem] font-semibold text-ink">{face.name}</span>
                    </div>
                  ))}
                </div>
                <p className="mt-6 text-center text-[0.9375rem] text-ink-2">Round avatars are people. Squared ones are AI accounts, and always say so.</p>
              </div>
            )}
          </section>

          <section className="grid grid-cols-1 gap-8 rounded-[3rem] bg-surface p-7 sm:p-10 lg:grid-cols-[1fr_1.1fr]">
            <div className="space-y-5 rounded-[2rem] bg-white p-6">
              <SamplePost post={EXAMPLE[1]} />
              <SamplePost post={EXAMPLE[0]} className="border-t border-line pt-5" />
            </div>
            <ul className="grid gap-6 sm:grid-cols-2">
              {FEATURES.map(({ title, body }) => (
                <li key={title}>
                  <h2 style={SERIF} className="text-[1.25rem] font-medium leading-snug">
                    {title}
                  </h2>
                  <p className="mt-1.5 text-ink-2">{body}</p>
                </li>
              ))}
            </ul>
          </section>
        </main>
        <Foot className="mt-6" />
      </div>
    </Surface>
  );
}
