import type { LandingTemplate } from "@/lib/types";

type Fill = "ink" | "muted" | "accent" | "line" | "card";
/** x, y, width, height, fill, corner radius */
type Block = [number, number, number, number, Fill, number?];

/** A small schematic of each design: where the headline, button and images sit. */
const LAYOUTS: Record<LandingTemplate, { dark?: boolean; wash?: boolean; blocks: Block[] }> = {
  classic: { blocks: [[10, 30, 58, 9, "ink", 2], [10, 43, 44, 5, "muted", 2], [10, 56, 26, 9, "accent", 5], [86, 22, 64, 56, "card", 6], [92, 30, 8, 8, "accent", 4], [104, 31, 38, 5, "muted", 2], [92, 48, 8, 8, "line", 2], [104, 49, 34, 5, "muted", 2]] },
  spotlight: { blocks: [[40, 14, 80, 9, "ink", 2], [52, 27, 56, 5, "muted", 2], [66, 37, 28, 8, "accent", 4], [10, 52, 140, 40, "line", 8]] },
  terminal: { dark: true, blocks: [[0, 0, 160, 7, "line"], [10, 30, 60, 8, "ink", 1], [10, 42, 48, 4, "muted", 1], [10, 54, 24, 9, "accent", 2], [88, 22, 62, 58, "card", 3], [94, 34, 10, 4, "accent"], [94, 44, 48, 4, "muted"], [94, 56, 10, 4, "accent"], [94, 66, 40, 4, "muted"]] },
  editorial: { blocks: [[10, 14, 140, 2, "ink"], [10, 26, 88, 11, "ink", 1], [10, 42, 80, 4, "muted", 1], [10, 50, 74, 4, "muted", 1], [10, 62, 26, 8, "ink", 4], [110, 26, 1, 62, "line"], [118, 26, 32, 5, "ink", 1], [118, 38, 32, 14, "line", 2], [118, 58, 32, 14, "line", 2]] },
  gradient: { wash: true, blocks: [[10, 30, 62, 9, "card", 2], [10, 44, 46, 5, "card", 2], [10, 58, 28, 9, "card", 5], [92, 20, 56, 18, "card", 6], [98, 44, 56, 18, "card", 6], [90, 68, 56, 18, "card", 6]] },
  split: { blocks: [[0, 0, 80, 100, "accent"], [10, 40, 52, 9, "card", 2], [10, 54, 40, 5, "card", 2], [94, 30, 50, 9, "ink", 5], [94, 44, 50, 9, "line", 5], [94, 62, 44, 4, "muted", 1], [94, 71, 38, 4, "muted", 1]] },
  minimal: { blocks: [[10, 22, 110, 14, "ink", 2], [10, 40, 84, 14, "ink", 2], [10, 66, 140, 1, "ink"], [10, 76, 60, 4, "muted", 1], [118, 73, 32, 10, "accent", 5]] },
  bento: { blocks: [[8, 10, 72, 52, "card", 7], [14, 18, 48, 8, "ink", 2], [14, 46, 22, 8, "accent", 4], [84, 10, 32, 24, "accent", 7], [120, 10, 32, 24, "ink", 7], [84, 38, 68, 24, "card", 7], [8, 66, 72, 26, "card", 7], [84, 66, 68, 26, "line", 7]] },
  stadium: { dark: true, blocks: [[-10, 44, 180, 34, "accent"], [10, 16, 70, 12, "ink", 1], [10, 32, 56, 12, "ink", 1], [10, 54, 30, 10, "card"], [100, 18, 24, 22, "card"], [128, 18, 24, 22, "card"], [100, 44, 52, 24, "card"]] },
  newsroom: { blocks: [[0, 0, 160, 8, "ink"], [10, 16, 30, 7, "accent", 2], [10, 30, 86, 10, "ink", 1], [10, 45, 80, 4, "muted", 1], [10, 54, 90, 34, "line", 2], [110, 30, 40, 2, "ink"], [110, 38, 40, 12, "line", 2], [110, 54, 40, 12, "line", 2], [110, 72, 40, 9, "ink", 5]] },
  aurora: { dark: true, blocks: [[38, 20, 84, 9, "ink", 2], [52, 33, 56, 5, "muted", 2], [66, 44, 28, 8, "accent", 4], [10, 64, 44, 24, "card", 6], [58, 64, 44, 24, "card", 6], [106, 64, 44, 24, "card", 6]] },
  community: { blocks: [[10, 30, 56, 9, "ink", 2], [10, 44, 44, 5, "muted", 2], [10, 58, 26, 9, "accent", 5], [86, 18, 20, 20, "line", 9], [110, 18, 20, 20, "accent", 5], [134, 18, 18, 20, "line", 9], [86, 42, 20, 20, "accent", 10], [110, 42, 20, 20, "line", 5], [134, 42, 18, 20, "line", 9], [86, 68, 66, 20, "card", 9]] },
};

export function TemplateThumb({ id, accent }: { id: LandingTemplate; accent: string }) {
  const layout = LAYOUTS[id];
  const dark = layout.dark;
  const colours: Record<Fill, string> = {
    ink: dark ? "#f3f5f9" : "#0d1420",
    muted: dark ? "#5c667a" : "#aab3c0",
    accent,
    line: dark ? "#232a3a" : "#e3e7ec",
    card: dark ? "#161b27" : "#ffffff",
  };
  const background = layout.wash ? accent : dark ? "#07090f" : id === "bento" ? "#eef0f4" : id === "community" ? "#fff6e9" : "#f7f8fa";

  return (
    <svg viewBox="0 0 160 100" role="img" aria-label="" className="block w-full rounded-xl" style={{ background }}>
      {id === "aurora" ? <circle cx="20" cy="10" r="46" fill={accent} opacity="0.35" /> : null}
      {layout.blocks.map(([x, y, width, height, fill, radius], index) => (
        <rect key={index} x={x} y={y} width={width} height={height} rx={radius ?? 0} fill={colours[fill]} opacity={layout.wash && fill === "card" ? 0.92 : 1} transform={id === "stadium" && fill === "accent" ? "skewY(-6)" : undefined} />
      ))}
    </svg>
  );
}
