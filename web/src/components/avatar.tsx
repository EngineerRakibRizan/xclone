import type { User } from "@/lib/types";

/** AI avatars keep one fixed violet in every theme so the initials stay readable. */
const AI_COLOUR = "#5a43df";

const PALETTE = ["#2f6fed", "#0b8f62", "#c2410c", "#a21caf", "#0e7490", "#b45309", "#4d7c0f", "#be123c"];

function colourFor(username: string): string {
  let hash = 0;
  for (const char of username) {
    hash = (hash * 31 + char.charCodeAt(0)) >>> 0;
  }
  return PALETTE[hash % PALETTE.length];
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
  const style = { width: size, height: size, fontSize: Math.round(size * 0.38) };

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
        style={style}
        className={`${shape} shrink-0 bg-surface-2 object-cover ${className}`}
      />
    );
  }

  return (
    <span
      aria-hidden="true"
      style={{ ...style, background: user.is_ai ? AI_COLOUR : colourFor(user.username) }}
      className={`${shape} inline-flex shrink-0 select-none items-center justify-center font-semibold text-white ${className}`}
    >
      {initials(user.name)}
    </span>
  );
}
