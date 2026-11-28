"use client";

import { createContext, Suspense, use, useContext } from "react";
import type { Brand } from "@/lib/types";
import { LogoMark } from "./logo";

/**
 * The current network's name and logo, for any component that shows the
 * brand. The root layout starts the lookup and hands the promise down, so
 * pages keep their instant static shell and the brand fills in as it lands.
 */
const BrandContext = createContext<Promise<Brand | null> | null>(null);

export function BrandProvider({ brand, children }: { brand: Promise<Brand | null>; children: React.ReactNode }) {
  return <BrandContext value={brand}>{children}</BrandContext>;
}

function useBrand(): Brand | null {
  const promise = useContext(BrandContext);
  return promise ? use(promise) : null;
}

/** A network's logo, or a tile with its initial in the brand colour. */
export function BrandMark({ brand, size }: { brand: Brand; size: number }) {
  if (brand.logoUrl) {
    return (
      // eslint-disable-next-line @next/next/no-img-element -- logos come from each network's own storage
      <img src={brand.logoUrl} alt="" width={size} height={size} className="shrink-0 object-cover" style={{ borderRadius: size * 0.26 }} />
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

function ResolvedLogo({ size, wordmark }: { size: number; wordmark: boolean }) {
  const brand = useBrand();

  if (!brand) {
    return <LogoMark size={size} />;
  }

  return (
    <span className="inline-flex min-w-0 items-center gap-2.5 text-ink">
      <BrandMark brand={brand} size={size} />
      {wordmark ? (
        <span className="truncate text-[1.15rem] font-bold tracking-tight">{brand.name}</span>
      ) : (
        <span className="sr-only">{brand.name}</span>
      )}
    </span>
  );
}

/** The network's logo and name. Shows an empty tile for the instant before it is known. */
export function BrandLogo({ size = 30, wordmark = true }: { size?: number; wordmark?: boolean }) {
  return (
    <Suspense fallback={<span className="skeleton block shrink-0" style={{ width: size, height: size, borderRadius: size * 0.26 }} />}>
      <ResolvedLogo size={size} wordmark={wordmark} />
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
