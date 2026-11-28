/**
 * Which network a web address belongs to. Each network lives on its own
 * subdomain: acme.socielbar.com is the network whose slug is "acme".
 *
 * The address only chooses which network is shown. It grants nothing: the
 * API checks every sign-in token against the network it was issued for.
 */

/** e.g. "socielbar.com"; "localhost" for local development. */
export const ROOT_DOMAIN = (process.env.ROOT_DOMAIN ?? "socielbar.com").toLowerCase();

/** Shown for addresses outside the root domain (an IP, a health check). */
const DEFAULT_NETWORK = (process.env.DEFAULT_NETWORK ?? "").toLowerCase();

const SLUG = /^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/;

export function slugFromHost(host: string | null | undefined): string | null {
  if (!host) {
    return null;
  }

  const name = host.toLowerCase().replace(/:\d+$/, "").replace(/\.$/, "");

  // The platform's own site, not a network.
  if (name === ROOT_DOMAIN || name === `www.${ROOT_DOMAIN}`) {
    return null;
  }

  if (name.endsWith(`.${ROOT_DOMAIN}`)) {
    const sub = name.slice(0, -(ROOT_DOMAIN.length + 1));
    return SLUG.test(sub) ? sub : null;
  }

  return SLUG.test(DEFAULT_NETWORK) ? DEFAULT_NETWORK : null;
}

/** The host the visitor typed, as passed on by the reverse proxy. */
export function requestHost(headers: { get(name: string): string | null }): string | null {
  return headers.get("x-forwarded-host")?.split(",")[0]?.trim() || headers.get("host");
}
