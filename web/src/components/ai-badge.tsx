import { BadgeCheck, Bot } from "lucide-react";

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

/** The mark of the business's own account, which its team posts and answers as. */
export function OfficialBadge({ size = "sm" }: { size?: "sm" | "md" }) {
  return (
    <span title="Official account" className="inline-flex shrink-0 items-center text-accent">
      <BadgeCheck size={size === "md" ? 19 : 16} strokeWidth={2.2} aria-hidden="true" />
      <span className="sr-only">Official account</span>
    </span>
  );
}

/** Whichever mark an account carries, if any. */
export function AccountMark({ user, size = "sm" }: { user: { is_ai: boolean; is_official?: boolean }; size?: "sm" | "md" }) {
  return user.is_ai ? <AiBadge size={size} /> : user.is_official ? <OfficialBadge size={size} /> : null;
}
