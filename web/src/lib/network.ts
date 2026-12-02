import "server-only";

import { cache } from "react";
import { cacheLife, cacheTag } from "next/cache";
import { headers } from "next/headers";
import { requestHost, slugFromHost } from "./host";
import type { Network, NetworkState } from "./types";

const API_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

/** The network slug for the request being rendered, or null on the root domain. */
export const currentSlug = cache(async (): Promise<string | null> => slugFromHost(requestHost(await headers())));

/**
 * A network's public details: name, brand and landing text. Cached for about
 * a minute per network, so landing pages don't call the API on every visit.
 * Suspending a network takes effect in the API at once; only this public
 * page can lag behind by that minute.
 */
async function loadNetwork(slug: string): Promise<NetworkState> {
  "use cache";
  cacheLife("minutes");
  // Dropped at once when an administrator changes the network (see lib/bff.ts).
  cacheTag("networks", `network:${slug}`);

  const response = await fetch(`${API_URL}/api/v1/network`, {
    headers: { Accept: "application/json", "X-Network": slug },
  });

  if (response.status === 404) {
    return { state: "missing" };
  }
  if (response.status === 403) {
    return { state: "suspended" };
  }
  if (!response.ok) {
    throw new Error(`Network lookup failed with status ${response.status}.`);
  }

  const { data } = (await response.json()) as { data: Network };
  return { state: "ok", network: { ...data, accent_color: safeColour(data.accent_color) } };
}

/** The network this request is for. Deduplicated within one render. */
export const getNetwork = cache(async (): Promise<NetworkState> => {
  const slug = await currentSlug();
  return slug ? loadNetwork(slug) : { state: "none" };
});

/** A network's own Terms or Privacy text, or null when it uses the standard page. */
export async function loadPageText(slug: string, page: "terms" | "privacy"): Promise<string | null> {
  "use cache";
  cacheLife("minutes");
  cacheTag("networks", `network:${slug}`);

  const response = await fetch(`${API_URL}/api/v1/network/pages/${page}`, { headers: { Accept: "application/json", "X-Network": slug } });

  return response.ok ? (((await response.json()) as { data: { text: string | null } }).data.text ?? null) : null;
}

/** Only ever put a plain hex colour into a style tag. */
function safeColour(value: string): string {
  return /^#[0-9a-fA-F]{6}$/.test(value) ? value.toLowerCase() : "#f2b01e";
}

/** Black or white, whichever reads better on the given colour. */
export function inkOn(hex: string): string {
  const [r, g, b] = [1, 3, 5].map((i) => {
    const channel = parseInt(hex.slice(i, i + 2), 16) / 255;
    return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;

  return luminance > 0.36 ? "#141414" : "#ffffff";
}
