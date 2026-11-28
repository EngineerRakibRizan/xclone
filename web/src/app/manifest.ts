import type { MetadataRoute } from "next";
import { PLATFORM } from "@/lib/config";
import { getNetwork } from "@/lib/network";

/** Lets phones install a network as an app (PWA), under the network's own name. */
export default async function manifest(): Promise<MetadataRoute.Manifest> {
  const result = await getNetwork();
  const network = result.state === "ok" ? result.network : null;

  return {
    name: network?.name ?? PLATFORM,
    short_name: (network?.name ?? PLATFORM).slice(0, 12),
    description: network?.intro ?? "Branded social networks for businesses.",
    start_url: "/home",
    display: "standalone",
    background_color: "#ffffff",
    theme_color: network?.accent_color ?? "#111a2b",
    icons: network?.logo_url
      ? [{ src: network.logo_url, sizes: "any" }]
      : [{ src: "/icon.svg", sizes: "any", type: "image/svg+xml" }],
  };
}
