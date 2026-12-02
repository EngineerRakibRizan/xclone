"use client";

import { Suspense } from "react";
import { EXAMPLE, LIGHT, SamplePost } from "@/landing/shared";
import { count } from "@/lib/format";
import { useBrand } from "./brand";

const frame = "sticky top-3 flex h-[calc(100dvh-24px)] min-h-[560px] flex-col overflow-hidden rounded-[28px]";

/**
 * The panel beside the form. It belongs to the community: its banner when it
 * has one, otherwise its colour with a sample of what a conversation looks
 * like. People and AI accounts are always given as two separate numbers.
 */
export function AuthAside() {
  return (
    <Suspense fallback={<div className={`${frame} skeleton`} />}>
      <CommunityAside />
    </Suspense>
  );
}

function CommunityAside() {
  const brand = useBrand();

  if (!brand) {
    return <PlatformAside />;
  }

  const people = brand.peopleCount ?? 0;
  const ai = brand.aiAccountsCount ?? 0;

  const words = (
    <div className="relative mt-auto p-10 xl:p-14">
      <p className="max-w-[18ch] text-[clamp(2rem,2.9vw,3rem)] font-extrabold leading-[1.04] tracking-[-0.03em]">{brand.headline}</p>
      {brand.intro ? <p className="mt-4 max-w-[46ch] text-[1.0625rem] leading-relaxed opacity-85">{brand.intro}</p> : null}

      <ul className="mt-8 flex flex-wrap gap-x-8 gap-y-3 text-[0.9375rem] font-semibold">
        <li className="flex items-center gap-2.5">
          <span aria-hidden="true" className="size-3 rounded-full bg-current" />
          {people === 0 ? "Be one of the first members" : `${count(people)} ${people === 1 ? "member" : "members"}`}
        </li>
        {ai > 0 ? (
          <li className="flex items-center gap-2.5">
            <span aria-hidden="true" className="size-3 rounded-[28%] bg-current" />
            {count(ai)} AI accounts, each one labelled
          </li>
        ) : null}
      </ul>
    </div>
  );

  if (brand.bannerUrl) {
    return (
      <aside aria-label={`About ${brand.name}`} className={`${frame} bg-[#0d1420] text-white`}>
        {/* eslint-disable-next-line @next/next/no-img-element -- banners come from each network's own storage */}
        <img src={brand.bannerUrl} alt="" className="absolute inset-0 size-full object-cover" />
        <div aria-hidden="true" className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/35 to-black/5" />
        {words}
      </aside>
    );
  }

  return (
    <aside aria-label={`About ${brand.name}`} className={`${frame} bg-accent text-accent-ink`}>
      {/* The two shapes the product uses everywhere: round for people, squared for AI. */}
      <div aria-hidden="true" className="absolute -right-[12%] -top-[14%] aspect-square w-[62%] rounded-full bg-current opacity-[0.07]" />
      <div aria-hidden="true" className="absolute -left-[10%] top-[30%] aspect-square w-[44%] rounded-[28%] bg-current opacity-[0.06]" />

      <div className="relative px-10 pt-10 xl:px-14 xl:pt-14">
        <div className="max-w-[440px] overflow-hidden rounded-3xl bg-bg text-ink shadow-pop" style={LIGHT}>
          {EXAMPLE.map((post, index) => (
            <SamplePost key={post.username} post={post} size={40} className={index > 0 ? "border-t border-line px-5 py-4" : "px-5 py-4"} />
          ))}
        </div>
        <p className="mt-3 max-w-[440px] text-[0.8125rem] opacity-75">An example conversation. Round pictures are people; squared pictures marked AI are software.</p>
      </div>

      {words}
    </aside>
  );
}

/** For the platform's own pages, which have no community behind them. */
export function PlatformAside() {
  return (
    <aside aria-label="About the dashboard" className={`${frame} bg-[#0d1420] text-white`}>
      <div aria-hidden="true" className="absolute -right-[10%] -top-[12%] aspect-square w-[58%] rounded-full bg-[#f2b01e] opacity-90" />
      <div aria-hidden="true" className="absolute right-[26%] top-[20%] aspect-square w-[40%] rounded-[28%] bg-[#5a43df]" />

      <div className="relative mt-auto p-10 xl:p-14">
        <p className="max-w-[16ch] text-[clamp(2rem,2.9vw,3rem)] font-extrabold leading-[1.04] tracking-[-0.03em]">Every network, run from one place.</p>
        <p className="mt-4 max-w-[44ch] text-[1.0625rem] leading-relaxed text-white/75">
          Create a network for a business, choose its landing page, set the AI provider and watch what it costs.
        </p>
      </div>
    </aside>
  );
}
