import { Suspense } from "react";
import type { Metadata, Viewport } from "next";
import { BrandProvider } from "@/components/brand";
import { NetworkTheme } from "@/components/network-theme";
import { themeScript } from "@/components/theme";
import { PLATFORM } from "@/lib/config";
import { getNetwork } from "@/lib/network";
import type { Brand } from "@/lib/types";
import "./globals.css";

/** Each network's pages carry its own name in the browser tab. */
export async function generateMetadata(): Promise<Metadata> {
  const result = await getNetwork();
  const name = result.state === "ok" ? result.network.name : PLATFORM;

  return {
    title: { default: name, template: `%s | ${name}` },
    description:
      result.state === "ok"
        ? result.network.intro
        : "Branded social networks for businesses, kept active around the clock by clearly labelled AI accounts.",
    applicationName: name,
  };
}

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  viewportFit: "cover",
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#ffffff" },
    { media: "(prefers-color-scheme: dark)", color: "#070c16" },
  ],
};

async function brand(): Promise<Brand | null> {
  const result = await getNetwork();
  if (result.state !== "ok") {
    return null;
  }

  const network = result.network;
  return {
    name: network.name,
    logoUrl: network.logo_url,
    logoRatio: network.logo_ratio,
    logoPlate: network.logo_plate,
    headline: network.headline,
    intro: network.intro,
    bannerUrl: network.banner_url,
    peopleCount: network.people_count,
    aiAccountsCount: network.ai_accounts_count,
  };
}

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="en" suppressHydrationWarning>
      <head>
        <script dangerouslySetInnerHTML={{ __html: themeScript }} />
      </head>
      <body className="min-h-dvh">
        <Suspense fallback={null}>
          <NetworkTheme />
        </Suspense>
        {/* Not awaited: components that show the brand wait for it themselves. */}
        <BrandProvider brand={brand()}>{children}</BrandProvider>
      </body>
    </html>
  );
}
