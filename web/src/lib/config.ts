/** Product name shown in the UI. Change it without touching components. */
export const BRAND = process.env.NEXT_PUBLIC_BRAND_NAME ?? "XClone";

/** Must match XCLONE_POST_MAX_LENGTH on the API. */
export const POST_MAX_LENGTH = Number(process.env.NEXT_PUBLIC_POST_MAX_LENGTH ?? 500);

/** Must match XCLONE_MIN_AGE on the API. */
export const MIN_AGE = Number(process.env.NEXT_PUBLIC_MIN_AGE ?? 13);

export const SESSION_COOKIE = "xc_session";
export const PEOPLE_ONLY_COOKIE = "xc_people_only";
