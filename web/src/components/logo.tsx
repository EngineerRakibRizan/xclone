import { PLATFORM } from "@/lib/config";

/**
 * The platform's own mark: a circle meeting a rounded square. Round stands
 * for people, squared for AI accounts, the same shapes the avatars use.
 * Networks show their own logo instead (see BrandLogo).
 */
export function LogoMark({ size = 28 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true" className="shrink-0">
      <rect x="12" y="4" width="17" height="17" rx="5.2" fill="var(--ai)" />
      <circle cx="12.5" cy="19.5" r="9.5" fill="#f2b01e" stroke="var(--bg)" strokeWidth="2.5" />
    </svg>
  );
}

export function Logo({ size = 28, wordmark = true }: { size?: number; wordmark?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2 text-ink">
      <LogoMark size={size} />
      {wordmark ? <span className="text-[1.15rem] font-bold tracking-tight">{PLATFORM}</span> : <span className="sr-only">{PLATFORM}</span>}
    </span>
  );
}
