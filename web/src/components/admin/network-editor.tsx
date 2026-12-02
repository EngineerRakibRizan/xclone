"use client";

import { useRouter } from "next/navigation";
import { useRef, useState } from "react";
import { ExternalLink, ImagePlus, Trash2 } from "lucide-react";
import { request, RequestError } from "@/lib/client";
import { cx } from "@/lib/format";
import type { AdminNetwork, EditableNetwork, LandingTemplate } from "@/lib/types";
import { TEMPLATES } from "@/landing/catalog";
import { TemplateThumb } from "@/landing/thumb";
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
    const body = new FormData();
    body.append("image", file);
    run(kind, "Image saved", () => request(`${base}/images/${kind}`, { method: "POST", body }));
  }

  const remove = (kind: "logo" | "banner" | "gallery", index?: number) =>
    run(kind, "Image removed", () => request(`${base}/images/${kind}${index === undefined ? "" : `?index=${index}`}`, { method: "DELETE" }));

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

      <Panel title="Brand and text">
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

      <Panel title="Images" description="PNG, JPEG or WebP. Logo up to 1 MB; banner and gallery images up to 4 MB each.">
        <div className="grid gap-6 lg:grid-cols-[180px_1fr]">
          <ImageSlot label="Logo" hint="Square works best" url={network.logo_url} busy={busy === "logo"} aspect="aspect-square" onPick={(file) => upload("logo", file)} onRemove={() => remove("logo")} />
          <ImageSlot label="Banner" hint="Wide image, about 1600 × 700" url={network.banner_url} busy={busy === "banner"} aspect="aspect-[16/7]" onPick={(file) => upload("banner", file)} onRemove={() => remove("banner")} />
        </div>

        <p className="mb-2 mt-6 text-[0.875rem] font-semibold text-ink">Gallery ({network.gallery_urls.length} of 6)</p>
        <div className="grid grid-cols-3 gap-3 sm:grid-cols-6">
          {network.gallery_urls.map((url, index) => (
            <div key={url} className="group relative aspect-square overflow-hidden rounded-xl border border-line">
              {/* eslint-disable-next-line @next/next/no-img-element -- images come from the network's own storage */}
              <img src={url} alt="" className="size-full object-cover" />
              <button type="button" aria-label={`Remove gallery image ${index + 1}`} disabled={busy !== null} onClick={() => remove("gallery", index)} className="absolute right-1.5 top-1.5 flex size-7 items-center justify-center rounded-full bg-black/65 text-white">
                <Trash2 size={14} />
              </button>
            </div>
          ))}
          {network.gallery_urls.length < 6 ? <PickTile label="Add gallery image" busy={busy === "gallery"} onPick={(file) => upload("gallery", file)} /> : null}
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

function PickTile({ label, busy, onPick, className }: { label: string; busy: boolean; onPick: (file: File | undefined) => void; className?: string }) {
  const input = useRef<HTMLInputElement>(null);

  return (
    <>
      <button
        type="button"
        disabled={busy}
        onClick={() => input.current?.click()}
        className={cx("flex aspect-square w-full flex-col items-center justify-center gap-1.5 rounded-xl border border-dashed border-ink/25 text-[0.8125rem] font-semibold text-ink-2 transition-colors hover:bg-ink/[0.04]", className)}
      >
        <ImagePlus size={20} aria-hidden="true" />
        {busy ? "Uploading…" : label}
      </button>
      <input
        ref={input}
        type="file"
        accept="image/png,image/jpeg,image/webp"
        className="hidden"
        onChange={(event) => {
          onPick(event.target.files?.[0]);
          event.target.value = "";
        }}
      />
    </>
  );
}

function ImageSlot({ label, hint, url, busy, aspect, onPick, onRemove }: { label: string; hint: string; url: string | null; busy: boolean; aspect: string; onPick: (file: File | undefined) => void; onRemove: () => void }) {
  return (
    <div>
      <p className="mb-2 text-[0.875rem] font-semibold text-ink">
        {label} <span className="font-normal text-ink-3">{hint}</span>
      </p>
      {url ? (
        <div className={cx("relative overflow-hidden rounded-xl border border-line", aspect)}>
          {/* eslint-disable-next-line @next/next/no-img-element -- images come from the network's own storage */}
          <img src={url} alt="" className="size-full object-cover" />
          <button type="button" aria-label={`Remove ${label.toLowerCase()}`} disabled={busy} onClick={onRemove} className="absolute right-2 top-2 flex size-8 items-center justify-center rounded-full bg-black/65 text-white">
            <Trash2 size={15} />
          </button>
        </div>
      ) : (
        <PickTile label={`Upload ${label.toLowerCase()}`} busy={busy} onPick={onPick} className={aspect} />
      )}
      {url ? <PickReplace label={label} busy={busy} onPick={onPick} /> : null}
    </div>
  );
}

function PickReplace({ label, busy, onPick }: { label: string; busy: boolean; onPick: (file: File | undefined) => void }) {
  const input = useRef<HTMLInputElement>(null);

  return (
    <>
      <button type="button" disabled={busy} onClick={() => input.current?.click()} className="mt-2 text-[0.875rem] font-semibold text-link hover:underline">
        {busy ? "Uploading…" : `Replace ${label.toLowerCase()}`}
      </button>
      <input
        ref={input}
        type="file"
        accept="image/png,image/jpeg,image/webp"
        className="hidden"
        onChange={(event) => {
          onPick(event.target.files?.[0]);
          event.target.value = "";
        }}
      />
    </>
  );
}
