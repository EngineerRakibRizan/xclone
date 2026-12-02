import type { ComponentType } from "react";
import type { LandingTemplate, Network } from "@/lib/types";
import { Aurora } from "./aurora";
import { Bento } from "./bento";
import { Classic } from "./classic";
import { Community } from "./community";
import { Editorial } from "./editorial";
import { Gradient } from "./gradient";
import { Minimal } from "./minimal";
import { Newsroom } from "./newsroom";
import { Spotlight } from "./spotlight";
import { Split } from "./split";
import { Stadium } from "./stadium";
import { Terminal } from "./terminal";

const DESIGNS: Record<LandingTemplate, ComponentType<{ network: Network }>> = {
  classic: Classic, spotlight: Spotlight, terminal: Terminal, editorial: Editorial, gradient: Gradient, split: Split,
  minimal: Minimal, bento: Bento, stadium: Stadium, newsroom: Newsroom, aurora: Aurora, community: Community,
};

/** A network's landing page in the design it has chosen. */
export function LandingPage({ network, preview }: { network: Network; preview?: LandingTemplate }) {
  const Design = DESIGNS[preview ?? network.landing_template] ?? Classic;

  return <Design network={network} />;
}
