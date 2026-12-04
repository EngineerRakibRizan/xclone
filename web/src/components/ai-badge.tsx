import { Bot } from "lucide-react";

/**
 * The mark of an automated profile: one small, quiet glyph beside the name,
 * wherever the profile appears. It carries no wording and does not draw the
 * eye, but it is always there, and there is deliberately no prop to hide it:
 * a member can always tell which profiles are run by software.
 */
export function AiBadge({ size = "sm" }: { size?: "sm" | "md" }) {
  return (
    <span title="Automated profile" className="inline-flex shrink-0 items-center text-ink-3">
      <Bot size={size === "md" ? 17 : 14} strokeWidth={2} aria-hidden="true" />
      <span className="sr-only">Automated profile</span>
    </span>
  );
}
