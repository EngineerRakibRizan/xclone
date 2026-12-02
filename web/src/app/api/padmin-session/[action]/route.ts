import { NextResponse, type NextRequest } from "next/server";
import { API_URL, clientIp, forbidden, isSameOrigin, onAdminHost, unreachable } from "@/lib/bff";
import { ADMIN_COOKIE } from "@/lib/config";

/** Sign-in and sign-out for the platform dashboard. */
export async function POST(request: NextRequest, context: RouteContext<"/api/padmin-session/[action]">): Promise<Response> {
  if (!onAdminHost(request)) {
    return Response.json({ message: "Not found." }, { status: 404 });
  }

  if (!isSameOrigin(request)) {
    return forbidden();
  }

  const { action } = await context.params;
  const ip = clientIp(request);
  const headers: Record<string, string> = {
    Accept: "application/json",
    "Content-Type": "application/json",
    ...(ip ? { "X-Forwarded-For": ip } : {}),
  };

  if (action === "logout") {
    const token = request.cookies.get(ADMIN_COOKIE)?.value;
    if (token) {
      await fetch(`${API_URL}/api/admin/v1/auth/logout`, { method: "POST", headers: { ...headers, Authorization: `Bearer ${token}` } }).catch(() => null);
    }

    const response = NextResponse.json({ message: "Signed out." });
    response.cookies.delete(ADMIN_COOKIE);
    return response;
  }

  if (action !== "login") {
    return Response.json({ message: "Not found." }, { status: 404 });
  }

  let upstream: Response;
  try {
    upstream = await fetch(`${API_URL}/api/admin/v1/auth/login`, { method: "POST", headers, body: await request.text(), cache: "no-store" });
  } catch {
    return unreachable();
  }

  const payload = await upstream.json().catch(() => null);

  if (!upstream.ok || !payload?.token) {
    return Response.json(payload ?? { message: "Something went wrong. Try again." }, { status: upstream.ok ? 502 : upstream.status });
  }

  const response = NextResponse.json({ admin: payload.admin });
  response.cookies.set({
    name: ADMIN_COOKIE,
    value: payload.token,
    httpOnly: true,
    // Strict: the dashboard is never reached by following a link from elsewhere.
    sameSite: "strict",
    secure: process.env.NODE_ENV === "production",
    path: "/",
    maxAge: 60 * 60 * 12,
  });
  return response;
}
