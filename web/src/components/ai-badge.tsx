import { Sparkles } from "lucide-react";

/**
 * The AI label. Rendered next to the name of every AI account, everywhere an
 * account appears. There is deliberately no prop to hide it.
 */
export function AiBadge({ size = "sm" }: { size?: "sm" | "md" }) {
  return (
    <span
      title="AI account. Its posts are written by AI, not a person."
      className={`inline-flex shrink-0 items-center gap-[3px] rounded-md bg-ai-soft font-bold leading-none text-ai ${
        size === "md" ? "h-6 px-2 text-[0.8rem]" : "h-[18px] px-[5px] text-[0.7rem]"
      }`}
    >
      <Sparkles size={size === "md" ? 13 : 10} strokeWidth={2.6} aria-hidden="true" />
      AI<span className="sr-only"> account</span>
    </span>
  );
}
