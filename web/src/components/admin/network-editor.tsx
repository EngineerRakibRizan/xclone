"use client";

import { useRouter } from "next/navigation";
import { useRef, useState } from "react";
import { ExternalLink, ImagePlus, Trash2 } from "lucide-react";
import { request, RequestError } from "@/lib/client";
import { cx } from "@/lib/format";
import type { AdminNetwork, EditableNetwork, LandingTemplate, LogoPlate } from "@/lib/types";
import { TEMPLATES } from "@/landing/catalog";
import { TemplateThumb } from "@/landing/thumb";
import { BrandMark, isWordmark } from "@/components/brand";
import { Button } from "@/components/ui";
import { Input, Notice, Panel, TextArea } from "./kit";

type Scope = { mode: "platform"; id: number } | { mode: "network" };

/** Both editors return the network in slightly different shapes. */
function normalise(scope: Scope, data: unknown): EditableNetwork {
  if (scope.mode === "network") {
    return data as EditableNetwork;
  }
  const network = data as AdminNetwork;
  return { ...network, banner_url: network.content.banner_url, gallery_urls: network.content.gallery_urls };
}

/**
 * Brand, landing design, images and legal pages for one network. Used by the
 * platform owner (any network) and by a network's own administrator.
 */
export function NetworkEditor({ scope, initial, previewUrl }: { scope: Scope; initial: EditableNetwork; previewUrl: string }) {
  const router = useRouter();
  const base = scope.mode === "platform" ? `/api/padmin/networks/${scope.id}` : "/api/x/manage/network";
  const [network, setNetwork] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);
  const [imageError, setImageError] = useState<string | null>(null);

  async function run(what: string, done: string, call: () => Promise<{ data: unknown }>) {
    setBusy(what);
    setMessage(null);
    try {
      const { data } = await call();
      setNetwork(normalise(scope, data));
      setMessage({ tone: "good", text: done });
      router.refresh();
    } catch (caught) {
      const error = caught instanceof RequestError ? caught : null;
      setMessage({ tone: "bad", text: (error && Object.values(error.errors)[0]?.[0]) || error?.message || "That didn't save. Try again." });
    } finally {
      setBusy(null);
    }
  }

  const save = (what: string, done: string, body: Record<string, unknown>) => run(what, done, () => request(base, { method: "PATCH", body }));

  function upload(kind: "logo" | "banner" | "gallery", file: File | undefined) {
    if (!file) return;
    const problem = imageProblem(kind, file);
    setImageError(problem);
    if (problem) return;
    const body = new FormData();
    body.append("image", file);
    run(kind, "Image saved", () => request(`${base}/images/${kind}`, { method: "POST", body }));
  }

  const remove = (kind: "logo" | "banner" | "gallery", index?: number) =>
    run(kind, "Image removed", () => request(`${base}/images/${kind}${index === undefined ? "" : `?index=${index}`}`, { method: "DELETE" }));

  const shown = { name: network.name, logoUrl: network.logo_url ?? "", logoRatio: network.logo_ratio, logoPlate: network.logo_plate };

  return (
    <div className="space-y-5">
      {message ? <Notice tone={message.tone}>{message.text}</Notice> : null}

      <Panel
        title="Landing page design"
        description="What visitors see before they sign in. Changing the design keeps your text, colour and images."
        action={
          <a href={previewUrl} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 text-[0.9375rem] font-semibold text-link hover:underline">
            Open landing page <ExternalLink size={15} aria-hidden="true" />
          </a>
        }
      >
        <div role="radiogroup" aria-label="Design" className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
          {TEMPLATES.map((template) => {
            const selected = network.landing_template === template.id;
            return (
              <button
                key={template.id}
                type="button"
                role="radio"
                aria-checked={selected}
                disabled={busy !== null}
                onClick={() => save("template", `Design changed to ${template.name}`, { landing_template: template.id as LandingTemplate })}
                className={cx(
                  "group rounded-2xl border p-2 text-left transition-[border-color,box-shadow]",
                  selected ? "border-link shadow-[0_0_0_1px_var(--link)]" : "border-line hover:border-ink/30",
                )}
              >
                <TemplateThumb id={template.id} accent={network.accent_color} />
                <span className="mt-2 block px-1 font-bold text-ink">{template.name}</span>
                <span className="block px-1 pb-1 text-[0.8125rem] leading-snug text-ink-3">{template.blurb}</span>
              </button>
            );
          })}
        </div>
      </Panel>

      <Panel title="Brand and text" id="brand">
        <form
          className="grid gap-4 sm:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            save("content", "Saved", {
              ...(scope.mode === "platform" ? { name: form.get("name") } : {}),
              accent_color: form.get("accent_color"),
              headline: form.get("headline") || null,
              intro: form.get("intro") || null,
            });
          }}
        >
          {scope.mode === "platform" ? (
            <Input label="Business name" name="name" defaultValue={network.name} required maxLength={80} />
          ) : (
            <Input label="Business name" name="name" defaultValue={network.name} disabled hint="Set by the platform owner." />
          )}
          <div>
            <span className="mb-1.5 block text-[0.875rem] font-semibold text-ink">Brand colour</span>
            <label className="flex h-11 items-center gap-3 rounded-xl border border-ink/15 px-2.5">
              <input type="color" name="accent_color" defaultValue={network.accent_color} aria-label="Brand colour" className="size-7 cursor-pointer rounded-md border-0 bg-transparent p-0" />
              <span className="text-ink-2">Used for buttons, the logo tile and highlights</span>
            </label>
          </div>
          <Input label="Headline" name="headline" defaultValue={network.headline_custom ?? ""} maxLength={120} placeholder={`Welcome to ${network.name}`} className="sm:col-span-2" />
          <div className="sm:col-span-2">
            <TextArea label="Introduction" name="intro" defaultValue={network.intro_custom ?? ""} maxLength={600} placeholder="Leave empty to use the standard introduction." />
          </div>
          <div className="sm:col-span-2">
            <Button type="submit" disabled={busy !== null}>
              {busy === "content" ? "Saving…" : "Save brand and text"}
            </Button>
          </div>
        </form>
      </Panel>

      <Panel title="Images" id="images" description="PNG, JPEG or WebP. Logo up to 1 MB; banner and gallery images up to 4 MB each.">
        {imageError ? (
          <div className="mb-5">
            <Notice tone="bad">{imageError}</Notice>
          </div>
        ) : null}

        <div className="grid gap-x-8 gap-y-7 lg:grid-cols-[minmax(0,300px)_minmax(0,1fr)]">
          <div>
            <SlotHeading label="Logo" hint="Square or wide. It is never cropped." />
            {network.logo_url ? (
              <>
                {/* The logo as it will appear on both backgrounds, with the chosen plate. */}
                <div className="grid grid-cols-2 overflow-hidden rounded-xl border border-line">
                  <LogoPreview brand={shown} className="bg-white" label="On light" labelClass="text-[#647082]" />
                  <LogoPreview brand={shown} className="bg-[#0d1420]" label="On dark" labelClass="text-[#a8b2c0]" />
                </div>
                <SlotActions label="logo" busy={busy === "logo"} disabled={busy !== null} onPick={(file) => upload("logo", file)} onRemove={() => remove("logo")} />
              </>
            ) : (
              <PickTile label="Upload logo" busy={busy === "logo"} onPick={(file) => upload("logo", file)} className="h-[124px]" />
            )}
            {network.logo_url ? (
              <div className="mt-4">
                <p id="plate-label" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
                  Behind the logo
                </p>
                <div role="radiogroup" aria-labelledby="plate-label" className="inline-flex rounded-xl border border-ink/15 p-0.5">
                  {PLATES.map((plate) => (
                    <button
                      key={plate.id}
                      type="button"
                      role="radio"
                      aria-checked={network.logo_plate === plate.id}
                      disabled={busy !== null}
                      onClick={() => save("plate", "Logo background saved", { logo_plate: plate.id })}
                      className={cx(
                        "h-8 rounded-[10px] px-3 text-[0.875rem] font-semibold transition-colors",
                        network.logo_plate === plate.id ? "bg-ink text-bg" : "text-ink-2 hover:bg-ink/[0.06]",
                      )}
                    >
                      {plate.label}
                    </button>
                  ))}
                </div>
                <p className="mt-1.5 text-[0.8125rem] leading-relaxed text-ink-3">Use a dark plate when the logo has white lettering, so it can be read on a white page.</p>
              </div>
            ) : null}
            <p className="mt-3 text-[0.8125rem] leading-relaxed text-ink-3">
              {isWordmark(network.logo_ratio)
                ? "This is a wide logo, so it is shown on its own, without the business name beside it."
                : "A wide logo that spells the name is shown on its own; a square one sits beside the business name."}
            </p>
          </div>

          <div>
            <SlotHeading label="Banner" hint="Wide image, about 1600 × 700" />
            {network.banner_url ? (
              <>
                <div className="aspect-[16/7] overflow-hidden rounded-xl border border-line bg-surface">
                  {/* eslint-disable-next-line @next/next/no-img-element -- images come from the network's own storage */}
                  <img src={network.banner_url} alt="" className="size-full object-cover" />
                </div>
                <SlotActions label="banner" busy={busy === "banner"} disabled={busy !== null} onPick={(file) => upload("banner", file)} onRemove={() => remove("banner")} />
              </>
            ) : (
              <PickTile label="Upload banner" busy={busy === "banner"} onPick={(file) => upload("banner", file)} className="aspect-[16/7]" />
            )}
            <p className="mt-3 text-[0.8125rem] leading-relaxed text-ink-3">Shown on landing designs that use a picture, and beside the sign-in form.</p>
          </div>
        </div>

        <div className="mt-8 border-t border-line pt-6">
          <SlotHeading label={`Gallery (${network.gallery_urls.length} of 6)`} hint="Used by designs with a picture grid" />
          <div className="grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            {network.gallery_urls.map((url, index) => (
              <div key={url} className="relative aspect-square overflow-hidden rounded-xl border border-line bg-surface">
                {/* eslint-disable-next-line @next/next/no-img-element -- images come from the network's own storage */}
                <img src={url} alt="" className="size-full object-cover" />
                <button type="button" aria-label={`Remove gallery image ${index + 1}`} disabled={busy !== null} onClick={() => remove("gallery", index)} className="absolute right-1.5 top-1.5 flex size-7 items-center justify-center rounded-full bg-black/65 text-white transition-colors hover:bg-black/85">
                  <Trash2 size={14} />
                </button>
              </div>
            ))}
            {network.gallery_urls.length < 6 ? <PickTile label="Add image" busy={busy === "gallery"} onPick={(file) => upload("gallery", file)} className="aspect-square" /> : null}
          </div>
        </div>
      </Panel>

      <Panel title="Terms and Privacy pages" description="Leave a box empty to show the standard page. Blank lines start a new paragraph. Have your own text reviewed by a lawyer.">
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            save("legal", "Pages saved", { terms_text: form.get("terms_text") || null, privacy_text: form.get("privacy_text") || null });
          }}
        >
          <TextArea label="Terms of use" name="terms_text" defaultValue={network.terms_text ?? ""} maxLength={20000} className="min-h-[160px]" />
          <TextArea label="Privacy" name="privacy_text" defaultValue={network.privacy_text ?? ""} maxLength={20000} className="min-h-[160px]" />
          <Button type="submit" disabled={busy !== null}>
            {busy === "legal" ? "Saving…" : "Save pages"}
          </Button>
        </form>
      </Panel>
    </div>
  );
}

const IMAGE_TYPES = ["image/png", "image/jpeg", "image/webp"];

/** Checked in the browser first, so a wrong file is refused before it is sent. */
function imageProblem(kind: "logo" | "banner" | "gallery", file: File): string | null {
  if (!IMAGE_TYPES.includes(file.type)) {
    return "Choose a PNG, JPEG or WebP image. SVG and GIF files are not accepted.";
  }
  const limit = kind === "logo" ? 1 : 4;
  if (file.size > limit * 1024 * 1024) {
    return `That file is ${(file.size / 1024 / 1024).toFixed(1)} MB. The ${kind === "logo" ? "logo" : "image"} can be at most ${limit} MB.`;
  }
  return null;
}

function SlotHeading({ label, hint }: { label: string; hint: string }) {
  return (
    <p className="mb-2.5 flex flex-wrap items-baseline gap-x-2 text-[0.875rem] font-semibold text-ink">
      {label} <span className="font-normal text-ink-3">{hint}</span>
    </p>
  );
}

const PLATES: { id: LogoPlate; label: string }[] = [
  { id: "none", label: "Nothing" },
  { id: "dark", label: "Dark plate" },
  { id: "light", label: "Light plate" },
];

function LogoPreview({ brand, className, label, labelClass }: { brand: { name: string; logoUrl: string; logoRatio: number | null; logoPlate: LogoPlate }; className: string; label: string; labelClass: string }) {
  return (
    <div className={cx("flex h-[124px] min-w-0 flex-col items-center justify-between px-3 pb-2 pt-3", className)}>
      <span className="flex min-h-0 w-full flex-1 items-center justify-center">
        <BrandMark brand={brand} size={isWordmark(brand.logoRatio) ? 34 : 56} />
      </span>
      <span className={cx("text-[0.75rem] font-medium", labelClass)}>{label}</span>
    </div>
  );
}

function PickTile({ label, busy, onPick, className }: { label: string; busy: boolean; onPick: (file: File | undefined) => void; className?: string }) {
  const input = useRef<HTMLInputElement>(null);

  return (
    <>
      <button
        type="button"
        disabled={busy}
        onClick={() => input.current?.click()}
        className={cx("flex w-full flex-col items-center justify-center gap-1.5 rounded-xl border border-dashed border-ink/25 bg-surface/60 text-[0.8125rem] font-semibold text-ink-2 transition-colors hover:border-ink/40 hover:bg-surface", className)}
      >
        <ImagePlus size={20} aria-hidden="true" />
        {busy ? "Uploading…" : label}
      </button>
      <FileInput ref={input} onPick={onPick} />
    </>
  );
}

function SlotActions({ label, busy, disabled, onPick, onRemove }: { label: string; busy: boolean; disabled: boolean; onPick: (file: File | undefined) => void; onRemove: () => void }) {
  const input = useRef<HTMLInputElement>(null);

  return (
    <div className="mt-2.5 flex items-center gap-5 text-[0.875rem] font-semibold">
      <button type="button" disabled={disabled} onClick={() => input.current?.click()} className="text-link hover:underline disabled:opacity-50">
        {busy ? "Working…" : `Replace ${label}`}
      </button>
      <button type="button" disabled={disabled} onClick={onRemove} className="text-ink-2 hover:text-danger hover:underline disabled:opacity-50">
        Remove
      </button>
      <FileInput ref={input} onPick={onPick} />
    </div>
  );
}

function FileInput({ ref, onPick }: { ref: React.Ref<HTMLInputElement>; onPick: (file: File | undefined) => void }) {
  return (
    <input
      ref={ref}
      type="file"
      accept={IMAGE_TYPES.join(",")}
      className="hidden"
      onChange={(event) => {
        onPick(event.target.files?.[0]);
        event.target.value = "";
      }}
    />
  );
}
