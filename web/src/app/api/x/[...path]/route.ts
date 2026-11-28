import type { NextRequest } from "next/server";
import { API_URL, clientIp, forbidden, isSameOrigin, networkSlug, noNetwork, unreachable } from "@/lib/bff";
import { SESSION_COOKIE } from "@/lib/config";

/**
 * Forwards browser requests to the Laravel API with the visitor's session
 * token attached. The token stays in an httpOnly cookie and never reaches
 * client-side JavaScript.
 */
async function forward(request: NextRequest, context: RouteContext<"/api/x/[...path]">): Promise<Response> {
  if (request.method !== "GET" && !isSameOrigin(request)) {
    return forbidden();
  }

  const network = networkSlug(request);
  if (!network) {
    return noNetwork();
  }

  const token = request.cookies.get(SESSION_COOKIE)?.value;
  if (!token) {
    return Response.json({ message: "Sign in to continue." }, { status: 401 });
  }

  const { path } = await context.params;
  const target = `${API_URL}/api/v1/${path.map(encodeURIComponent).join("/")}${request.nextUrl.search}`;

  const headers = new Headers({ Accept: "application/json", Authorization: `Bearer ${token}`, "X-Network": network });
  const contentType = request.headers.get("content-type");
  if (contentType) headers.set("Content-Type", contentType);
  const ip = clientIp(request);
  if (ip) headers.set("X-Forwarded-For", ip);

  const hasBody = request.method !== "GET" && request.method !== "DELETE";

  let upstream: Response;
  try {
    upstream = await fetch(target, {
      method: request.method,
      headers,
      body: hasBody ? await request.arrayBuffer() : undefined,
      cache: "no-store",
    });
  } catch {
    return unreachable();
  }

  const response = new Response(upstream.body, {
    status: upstream.status,
    headers: {
      "Content-Type": upstream.headers.get("content-type") ?? "application/json",
      "Cache-Control": "private, no-store",
    },
  });

  if (upstream.status === 401) {
    // Token expired or revoked: drop the cookie so the app shows the sign-in page.
    response.headers.append("Set-Cookie", `${SESSION_COOKIE}=; Path=/; Max-Age=0; HttpOnly; SameSite=Lax`);
  }

  return response;
}

export { forward as GET, forward as POST, forward as PUT, forward as PATCH, forward as DELETE };
