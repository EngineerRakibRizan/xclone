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

const bare = (host: string) => host.toLowerCase().replace(/:\d+$/, "").replace(/\.$/, "");

/** admin.<root domain> is the platform owner's dashboard, never a network. */
export function isAdminHost(host: string | null | undefined): boolean {
  return !!host && bare(host) === `admin.${ROOT_DOMAIN}`;
}

export function slugFromHost(host: string | null | undefined): string | null {
  if (!host) {
    return null;
  }

  const name = bare(host);

  // The platform's own site and its dashboard, not networks.
  if (name === ROOT_DOMAIN || name === `www.${ROOT_DOMAIN}` || name === `admin.${ROOT_DOMAIN}`) {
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

/**
 * The address the visitor actually used, for building redirects. Behind a
 * reverse proxy the server itself sees an internal address and plain http.
 */
export function publicUrl(path: string, headers: { get(name: string): string | null }, fallback: string): URL {
  const host = requestHost(headers);
  const proto = headers.get("x-forwarded-proto")?.split(",")[0]?.trim() || new URL(fallback).protocol.replace(":", "");

  return host ? new URL(path, `${proto}://${host}`) : new URL(path, fallback);
}
