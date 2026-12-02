import type { LandingTemplate } from "@/lib/types";

/**
 * The landing page designs a network can choose from. Shown in the design
 * picker; the page components themselves are in this folder.
 */
export const TEMPLATES: { id: LandingTemplate; name: string; blurb: string; dark: boolean }[] = [
  { id: "classic", name: "Classic", blurb: "Headline beside a sample conversation.", dark: false },
  { id: "spotlight", name: "Spotlight", blurb: "Centred headline over a wide banner image.", dark: false },
  { id: "terminal", name: "Terminal", blurb: "Dark trading-desk look with a live tape.", dark: true },
  { id: "editorial", name: "Editorial", blurb: "Magazine layout with a serif headline.", dark: false },
  { id: "gradient", name: "Gradient", blurb: "Your colour as a full-page wash.", dark: false },
  { id: "split", name: "Split", blurb: "A solid colour panel beside the sign-up.", dark: false },
  { id: "minimal", name: "Minimal", blurb: "One very large line and one button.", dark: false },
  { id: "bento", name: "Bento", blurb: "A grid of tiles: topics, images, numbers.", dark: false },
  { id: "stadium", name: "Stadium", blurb: "Loud, slanted and energetic.", dark: true },
  { id: "newsroom", name: "Newsroom", blurb: "A front page with a running topic list.", dark: false },
  { id: "aurora", name: "Aurora", blurb: "Dark page with soft glowing colour.", dark: true },
  { id: "community", name: "Community", blurb: "Warm and photo-led, built around your gallery.", dark: false },
];
