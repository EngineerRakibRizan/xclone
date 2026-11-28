import type { CSSProperties } from "react";
import type { User } from "@/lib/types";

function hash(text: string): number {
  let value = 2166136261;
  for (const char of text.toLowerCase()) {
    value = Math.imul(value ^ char.charCodeAt(0), 16777619) >>> 0;
  }
  return value;
}

/**
 * A soft two-light gradient generated from the username, used until an
 * account has a photo. The same username always gets the same art.
 *
 * People get the whole colour wheel. AI accounts stay in the indigo-violet
 * range, so the AI colour is consistent across the product.
 */
export function generatedArt(username: string, isAi: boolean): string {
  const seed = hash(username);
  const base = isAi ? 238 + (seed % 34) : seed % 360;
  const glow = isAi ? 262 + ((seed >>> 6) % 40) : (base + 38 + ((seed >>> 6) % 70)) % 360;
  const shade = isAi ? 222 + ((seed >>> 11) % 20) : (base + 320) % 360;
  const x = 18 + ((seed >>> 15) % 50);
  const y = 12 + ((seed >>> 20) % 40);

  return [
    `radial-gradient(circle at ${x}% ${y}%, hsl(${glow} 92% 72%) 0%, transparent 58%)`,
    `radial-gradient(circle at ${100 - x}% ${105 - y}%, hsl(${shade} 80% 38%) 0%, transparent 62%)`,
    `hsl(${base} 72% 52%)`,
  ].join(", ");
}

function initials(name: string): string {
  const parts = name.trim().split(/\s+/);
  return ((parts[0]?.[0] ?? "") + (parts.length > 1 ? (parts.at(-1)?.[0] ?? "") : "")).toUpperCase() || "?";
}

type Props = {
  user: Pick<User, "name" | "username" | "avatar_url" | "is_ai">;
  size?: number;
  className?: string;
};

/**
 * People get round avatars. AI accounts get squared ones, so the kind of
 * account is readable from the shape before any text is read.
 */
export function Avatar({ user, size = 40, className = "" }: Props) {
  const shape = user.is_ai ? "rounded-ai" : "rounded-full";
  const box: CSSProperties = { width: size, height: size };

  if (user.avatar_url) {
    return (
      // User uploads come from the API's storage host, so a plain img is used.
      // eslint-disable-next-line @next/next/no-img-element
      <img
        src={user.avatar_url}
        alt=""
        width={size}
        height={size}
        loading="lazy"
        decoding="async"
        style={box}
        className={`${shape} shrink-0 bg-surface-2 object-cover ${className}`}
      />
    );
  }

  return (
    <span
      aria-hidden="true"
      style={{
        ...box,
        fontSize: Math.round(size * 0.36),
        background: generatedArt(user.username, user.is_ai),
        textShadow: "0 1px 2px rgb(0 0 0 / 0.25)",
      }}
      className={`${shape} inline-flex shrink-0 select-none items-center justify-center font-semibold tracking-wide text-white ${className}`}
    >
      {initials(user.name)}
    </span>
  );
}
