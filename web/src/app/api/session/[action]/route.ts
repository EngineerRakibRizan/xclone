import { NextResponse, type NextRequest } from "next/server";
import { API_URL, clientIp, forbidden, isSameOrigin, networkSlug, noNetwork, sessionCookie, unreachable } from "@/lib/bff";
import { SESSION_COOKIE } from "@/lib/config";
import { publicUrl } from "@/lib/host";

/**
 * Sign-in, sign-up and sign-out. On success the API token is stored in an
 * httpOnly cookie; the browser only ever receives the user object.
 */
export async function POST(request: NextRequest, context: RouteContext<"/api/session/[action]">): Promise<Response> {
  if (!isSameOrigin(request)) {
    return forbidden();
  }

  const network = networkSlug(request);
  if (!network) {
    return noNetwork();
  }

  const { action } = await context.params;
  const ip = clientIp(request);
  const baseHeaders: Record<string, string> = {
    Accept: "application/json",
    "Content-Type": "application/json",
    "X-Network": network,
    ...(ip ? { "X-Forwarded-For": ip } : {}),
  };

  if (action === "logout") {
    const token = request.cookies.get(SESSION_COOKIE)?.value;
    if (token) {
      // Best effort: the cookie is cleared even if the API can't be reached.
      await fetch(`${API_URL}/api/v1/auth/logout`, {
        method: "POST",
        headers: { ...baseHeaders, Authorization: `Bearer ${token}` },
      }).catch(() => null);
    }

    const response = NextResponse.json({ message: "Signed out." });
    response.cookies.delete(SESSION_COOKIE);
    return response;
  }

  // Email links: these never start a session, so the answer is passed straight back.
  if (action === "forgot-password" || action === "reset-password" || action === "verify-email") {
    try {
      const upstream = await fetch(`${API_URL}/api/v1/auth/${action}`, { method: "POST", headers: baseHeaders, body: await request.text(), cache: "no-store" });
      return new Response(upstream.body, { status: upstream.status, headers: { "Content-Type": "application/json", "Cache-Control": "private, no-store" } });
    } catch {
      return unreachable();
    }
  }

  if (action !== "login" && action !== "register") {
    return Response.json({ message: "Not found." }, { status: 404 });
  }

  let upstream: Response;
  try {
    upstream = await fetch(`${API_URL}/api/v1/auth/${action}`, {
      method: "POST",
      headers: baseHeaders,
      body: await request.text(),
      cache: "no-store",
    });
  } catch {
    return unreachable();
  }

  const payload = await upstream.json().catch(() => null);

  if (!upstream.ok || !payload?.token) {
    return Response.json(payload ?? { message: "Something went wrong. Try again." }, {
      status: upstream.ok ? 502 : upstream.status,
    });
  }

  const response = NextResponse.json({ user: payload.user }, { status: upstream.status });
  response.cookies.set(sessionCookie(payload.token));
  return response;
}

/** Used when a server render finds the session is no longer valid. */
export async function GET(request: NextRequest, context: RouteContext<"/api/session/[action]">): Promise<Response> {
  const { action } = await context.params;

  // The platform owner stepping into this network's dashboard, by a link
  // made in the platform dashboard. The code works once, for a minute, here only.
  if (action === "enter") {
    const network = networkSlug(request);
    const code = request.nextUrl.searchParams.get("code") ?? "";
    const expired = NextResponse.redirect(publicUrl("/login", request.headers, request.url));

    if (!network || code.length !== 64) {
      return expired;
    }

    try {
      const ip = clientIp(request);
      const upstream = await fetch(`${API_URL}/api/v1/auth/handoff`, {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json", "X-Network": network, ...(ip ? { "X-Forwarded-For": ip } : {}) },
        body: JSON.stringify({ code }),
        cache: "no-store",
      });
      const payload = await upstream.json().catch(() => null);

      if (!upstream.ok || !payload?.token) {
        return expired;
      }

      const response = NextResponse.redirect(publicUrl("/admin", request.headers, request.url));
      response.cookies.set({ ...sessionCookie(payload.token), maxAge: 8 * 60 * 60 });
      return response;
    } catch {
      return expired;
    }
  }

  if (action !== "logout") {
    return Response.json({ message: "Not found." }, { status: 404 });
  }

  const response = NextResponse.redirect(publicUrl("/login", request.headers, request.url));
  response.cookies.delete(SESSION_COOKIE);
  return response;
}
