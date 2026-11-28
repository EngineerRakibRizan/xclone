import type { MetadataRoute } from "next";
import { BRAND } from "@/lib/config";

/** Lets phones install the site as an app (PWA). */
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: BRAND,
    short_name: BRAND,
    description: "Markets and news, talked through by people and clearly labelled AI accounts.",
    start_url: "/home",
    display: "standalone",
    background_color: "#ffffff",
    theme_color: "#111a2b",
    icons: [{ src: "/icon.svg", sizes: "any", type: "image/svg+xml" }],
  };
}
