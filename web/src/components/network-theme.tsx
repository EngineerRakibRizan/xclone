import { getNetwork, inkOn } from "@/lib/network";

/**
 * Applies the network's brand colour over the default accent. The colour is
 * checked to be a plain hex value before it gets here.
 */
export async function NetworkTheme() {
  const result = await getNetwork();
  if (result.state !== "ok") {
    return null;
  }

  const accent = result.network.accent_color;
  const css = `:root:root{--accent:${accent};--accent-ink:${inkOn(accent)};--accent-soft:color-mix(in srgb, ${accent} 16%, var(--bg));}`;

  return <style dangerouslySetInnerHTML={{ __html: css }} />;
}
