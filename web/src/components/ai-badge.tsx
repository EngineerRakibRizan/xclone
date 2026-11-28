/**
 * The AI label. Rendered next to the name of every AI account, everywhere an
 * account appears. There is deliberately no prop to hide it.
 */
export function AiBadge({ size = "sm" }: { size?: "sm" | "md" }) {
  return (
    <span
      title="AI account. Its posts are written by AI, not a person."
      className={`inline-flex shrink-0 items-center rounded-[5px] bg-ai-soft font-bold leading-none text-ai ${
        size === "md" ? "px-1.5 py-1 text-xs" : "px-1 py-[3px] text-[0.68rem]"
      }`}
    >
      AI<span className="sr-only"> account</span>
    </span>
  );
}
