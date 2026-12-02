"use client";

import { createContext, Suspense, use, useContext } from "react";
import type { Brand } from "@/lib/types";
import { Logo } from "./logo";

/**
 * The current network's name and logo, for any component that shows the
 * brand. The root layout starts the lookup and hands the promise down, so
 * pages keep their instant static shell and the brand fills in as it lands.
 */
const BrandContext = createContext<Promise<Brand | null> | null>(null);

export function BrandProvider({ brand, children }: { brand: Promise<Brand | null>; children: React.ReactNode }) {
  return <BrandContext value={brand}>{children}</BrandContext>;
}

export function useBrand(): Brand | null {
  const promise = useContext(BrandContext);
  return promise ? use(promise) : null;
}

/** A logo this much wider than tall is a wordmark: it already spells the name. */
export const isWordmark = (ratio?: number | null) => (ratio ?? 1) >= 1.6;

type Shown = Pick<Brand, "name" | "logoUrl" | "logoRatio" | "logoPlate">;

export const PLATE = { dark: "#0d1420", light: "#ffffff" } as const;

/**
 * A network's logo, or a tile with its initial in the brand colour. Logos
 * are never cropped: a square one sits in the tile, a wide one keeps its
 * full width at the same height. A logo drawn for a dark background (white
 * lettering) can sit on a dark plate so it stays readable on a white page.
 */
export function BrandMark({ brand, size }: { brand: Shown; size: number }) {
  const plate = brand.logoPlate && brand.logoPlate !== "none" ? PLATE[brand.logoPlate] : null;

  if (brand.logoUrl && isWordmark(brand.logoRatio)) {
    const height = Math.round(size * 1.1);
    // With a plate, the lettering shrinks a little so the plate is the same height.
    const inner = plate ? Math.round(height * 0.62) : height;
    const image = (
      // eslint-disable-next-line @next/next/no-img-element -- logos come from each network's own storage
      <img src={brand.logoUrl} alt={brand.name} height={inner} className="w-auto shrink-0 object-contain object-left" style={{ height: inner, maxWidth: `min(100%, ${Math.round(inner * 6)}px)` }} />
    );

    return plate ? (
      <span className="inline-flex max-w-full shrink-0 items-center" style={{ height, background: plate, borderRadius: height * 0.28, paddingInline: height * 0.34 }}>
        {image}
      </span>
    ) : (
      image
    );
  }

  if (brand.logoUrl) {
    return (
      // eslint-disable-next-line @next/next/no-img-element -- logos come from each network's own storage
      <img
        src={brand.logoUrl}
        alt=""
        width={size}
        height={size}
        className="shrink-0 object-contain"
        style={{ width: size, height: size, borderRadius: size * 0.26, ...(plate ? { background: plate, padding: size * 0.1 } : {}) }}
      />
    );
  }

  return (
    <span
      aria-hidden="true"
      className="flex shrink-0 items-center justify-center bg-accent font-extrabold leading-none text-accent-ink"
      style={{ width: size, height: size, borderRadius: size * 0.26, fontSize: size * 0.52 }}
    >
      {Array.from(brand.name.trim())[0]?.toUpperCase() ?? "S"}
    </span>
  );
}

/**
 * A fixed square for lists and headings that already print the name. A wide
 * wordmark would be unreadable squeezed into a small square, so those show
 * the initial in the brand colour instead.
 */
export function BrandTile({ brand, size }: { brand: Shown; size: number }) {
  return <BrandMark brand={brand.logoUrl && isWordmark(brand.logoRatio) ? { name: brand.name, logoUrl: null } : brand} size={size} />;
}

function ResolvedLogo({ size, wordmark, compact }: { size: number; wordmark: boolean; compact: boolean }) {
  const brand = useBrand();

  if (brand && compact) {
    return (
      <>
        <BrandTile brand={brand} size={size} />
        <span className="sr-only">{brand.name}</span>
      </>
    );
  }

  if (!brand) {
    return <Logo size={size} wordmark={wordmark} />;
  }

  // A wordmark logo carries the name itself, so the name is not repeated beside it.
  const showName = wordmark && !(brand.logoUrl && isWordmark(brand.logoRatio));

  return (
    <span className="inline-flex min-w-0 items-center gap-2.5 text-ink">
      <BrandMark brand={brand} size={size} />
      {showName ? (
        <span className="truncate text-[1.15rem] font-bold tracking-tight">{brand.name}</span>
      ) : (
        <span className="sr-only">{brand.name}</span>
      )}
    </span>
  );
}

/** The network's logo and name. Shows an empty tile for the instant before it is known. */
export function BrandLogo({ size = 30, wordmark = true, compact = false }: { size?: number; wordmark?: boolean; /** A square spot: a wide logo is replaced by the initial tile. */ compact?: boolean }) {
  return (
    <Suspense fallback={<span className="skeleton block shrink-0" style={{ width: size, height: size, borderRadius: size * 0.26 }} />}>
      <ResolvedLogo size={size} wordmark={wordmark} compact={compact} />
    </Suspense>
  );
}

function ResolvedName({ fallback }: { fallback: string }) {
  return <>{useBrand()?.name ?? fallback}</>;
}

/** The network's name inside a sentence. */
export function BrandName({ fallback = "this community" }: { fallback?: string }) {
  return (
    <Suspense fallback={fallback}>
      <ResolvedName fallback={fallback} />
    </Suspense>
  );
}
