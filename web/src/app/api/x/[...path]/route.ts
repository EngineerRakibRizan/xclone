import type { NextRequest } from "next/server";
import { API_URL, apiPath, forbidden, isSameOrigin, networkSlug, noNetwork, relay } from "@/lib/bff";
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
  const safe = apiPath(path);
  if (!safe) {
    return Response.json({ message: "Not found." }, { status: 404 });
  }
  const target = `${API_URL}/api/v1/${safe}${request.nextUrl.search}`;

  return relay(request, target, { Authorization: `Bearer ${token}`, "X-Network": network }, SESSION_COOKIE, path[0] === "manage" ? `network:${network}` : undefined);
}

export { forward as GET, forward as POST, forward as PUT, forward as PATCH, forward as DELETE };
