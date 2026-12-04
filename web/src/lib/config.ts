/** The platform's own name. Each network shows its own name and logo instead. */
export const PLATFORM = process.env.NEXT_PUBLIC_PLATFORM_NAME ?? "Sociel Bar";

/** Must match XCLONE_POST_MAX_LENGTH on the API. */
export const POST_MAX_LENGTH = Number(process.env.NEXT_PUBLIC_POST_MAX_LENGTH ?? 500);

/** Must match XCLONE_MIN_AGE on the API. */
export const MIN_AGE = Number(process.env.NEXT_PUBLIC_MIN_AGE ?? 13);

/** Pictures and video on posts. Off by default: the network is text only. Must match XCLONE_MEDIA on the API. */
export const MEDIA_ENABLED = process.env.NEXT_PUBLIC_MEDIA === "1";

export const SESSION_COOKIE = "xc_session";
/** The platform owner's dashboard session. Only ever set on the admin address. */
export const ADMIN_COOKIE = "sb_admin";
export const PEOPLE_ONLY_COOKIE = "xc_people_only";
