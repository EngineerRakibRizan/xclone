import type { NextRequest } from "next/server";
import { API_URL, apiPath, forbidden, isSameOrigin, onAdminHost, relay } from "@/lib/bff";
import { ADMIN_COOKIE } from "@/lib/config";

/**
 * The platform dashboard's calls to the API. Only answers on the dashboard's
 * own address, so a network's pages can never reach it.
 */
async function forward(request: NextRequest, context: RouteContext<"/api/padmin/[...path]">): Promise<Response> {
  if (!onAdminHost(request)) {
    return Response.json({ message: "Not found." }, { status: 404 });
  }

  if (request.method !== "GET" && !isSameOrigin(request)) {
    return forbidden();
  }

  const token = request.cookies.get(ADMIN_COOKIE)?.value;
  if (!token) {
    return Response.json({ message: "Sign in to continue." }, { status: 401 });
  }

  const { path } = await context.params;
  const safe = apiPath(path);
  if (!safe) {
    return Response.json({ message: "Not found." }, { status: 404 });
  }
  const target = `${API_URL}/api/admin/v1/${safe}${request.nextUrl.search}`;

  return relay(request, target, { Authorization: `Bearer ${token}` }, ADMIN_COOKIE, path[0] === "networks" ? "networks" : undefined);
}

export { forward as GET, forward as POST, forward as PUT, forward as PATCH, forward as DELETE };
