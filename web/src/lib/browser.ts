/** Small helpers that touch browser globals. Call them from event handlers. */

export function setCookie(name: string, value: string, maxAgeSeconds = 60 * 60 * 24 * 365): void {
  document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${maxAgeSeconds}; samesite=lax`;
}

/**
 * Full page load to another page of this app. Used after signing in or out,
 * so nothing cached for the previous session survives in the browser.
 */
export function hardNavigate(path: string): void {
  window.location.assign(path);
}
