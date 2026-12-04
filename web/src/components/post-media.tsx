"use client";

import { useEffect, useState } from "react";
import { X } from "lucide-react";
import { cx } from "@/lib/format";
import type { PostMediaItem } from "@/lib/types";

/**
 * Pictures or a short video shown with a post, laid out the way X does:
 * one picture fills the width, two sit side by side, three and four tile.
 * Pictures open full size in a lightbox. A small credit line sits underneath,
 * since library media is used with attribution.
 */
export function PostMedia({ media }: { media?: PostMediaItem[] }) {
  const [open, setOpen] = useState<number | null>(null);

  if (!media || media.length === 0) return null;

  const video = media.find((m) => m.kind === "video");
  if (video) {
    return (
      <figure data-interactive className="mt-3">
        <video
          controls
          playsInline
          preload="metadata"
          poster={video.poster_url ?? undefined}
          className="w-full rounded-2xl border border-line bg-black"
        >
          <source src={video.url} type="video/mp4" />
        </video>
        <Credit item={video} />
      </figure>
    );
  }

  const images = media.filter((m) => m.kind === "image").slice(0, 4);
  const n = images.length;

  return (
    <>
      <figure
        data-interactive
        className={cx(
          "mt-3 grid gap-0.5 overflow-hidden rounded-2xl border border-line",
          n === 1 ? "grid-cols-1" : "grid-cols-2",
          n === 3 && "grid-rows-2",
        )}
      >
        {images.map((item, i) => (
          <button
            key={item.url}
            type="button"
            onClick={() => setOpen(i)}
            aria-label={item.alt ? `Open picture: ${item.alt}` : "Open picture"}
            className={cx(
              "group relative block overflow-hidden bg-surface",
              n === 1 ? "aspect-[16/9]" : "aspect-square",
              n === 3 && i === 0 && "row-span-2 aspect-auto",
            )}
          >
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={item.url}
              alt={item.alt ?? ""}
              loading="lazy"
              className="size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
            />
          </button>
        ))}
      </figure>
      <Credit item={images[0]} />

      {open !== null ? <Lightbox items={images} index={open} onClose={() => setOpen(null)} /> : null}
    </>
  );
}

function Credit({ item }: { item: PostMediaItem }) {
  if (!item.credit) return null;
  const label = `Media: ${item.credit}`;

  return (
    <figcaption className="mt-1 text-[0.75rem] text-ink-3">
      {item.credit_url ? (
        <a href={item.credit_url} target="_blank" rel="noopener noreferrer nofollow" data-interactive className="hover:underline">
          {label}
        </a>
      ) : (
        label
      )}
    </figcaption>
  );
}

function Lightbox({ items, index, onClose }: { items: PostMediaItem[]; index: number; onClose: () => void }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = "";
    };
  }, [onClose]);

  const item = items[index];

  return (
    <div
      role="dialog"
      aria-modal="true"
      data-interactive
      onClick={onClose}
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4 backdrop-blur-sm"
    >
      <button
        type="button"
        onClick={onClose}
        aria-label="Close"
        className="absolute left-4 top-4 flex size-10 items-center justify-center rounded-full bg-black/40 text-white transition-colors hover:bg-black/70"
      >
        <X size={22} />
      </button>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={item.url} alt={item.alt ?? ""} onClick={(e) => e.stopPropagation()} className="max-h-full max-w-full rounded-lg object-contain" />
    </div>
  );
}
