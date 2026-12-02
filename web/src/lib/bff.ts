import "server-only";

import { revalidateTag } from "next/cache";
import type { NextRequest } from "next/server";
import { SESSION_COOKIE } from "./config";
import { isAdminHost, requestHost, slugFromHost } from "./host";

export const API_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

const THIRTY_DAYS = 60 * 60 * 24 * 30;

export const sessionCookie = (token: string) => ({
  name: SESSION_COOKIE,
  value: token,
  httpOnly: true,
  sameSite: "lax" as const,
  secure: process.env.NODE_ENV === "production",
  path: "/",
  maxAge: THIRTY_DAYS,
});

/**
 * Refuses state-changing requests that come from another site. The session
 * cookie is SameSite=Lax already; this is a second check.
 */
export function isSameOrigin(request: NextRequest): boolean {
  const origin = request.headers.get("origin");
  if (!origin) {
    return true; // Non-browser clients and same-origin GETs send no Origin.
  }

  const host = requestHost(request.headers);
  try {
    return new URL(origin).host === host;
  } catch {
    return false;
  }
}

/** The visitor's address, passed on so the API can rate-limit per person. */
export function clientIp(request: NextRequest): string | null {
  return request.headers.get("x-forwarded-for")?.split(",")[0]?.trim() || null;
}

/** The network this request's address belongs to, sent to the API as X-Network. */
export function networkSlug(request: NextRequest): string | null {
  return slugFromHost(requestHost(request.headers));
}

/**
 * Builds the API path from the requested segments. Refuses "." and "..",
 * which would let a request climb out of the part of the API it belongs to.
 */
export function apiPath(segments: string[]): string | null {
  return segments.some((segment) => segment === "." || segment === ".." || segment === "") ? null : segments.map(encodeURIComponent).join("/");
}

export function onAdminHost(request: NextRequest): boolean {
  return isAdminHost(requestHost(request.headers));
}

/**
 * Pass a browser request on to the API with the given credentials, and
 * hand the answer back. Used for members and for the platform dashboard.
 */
export async function relay(request: NextRequest, target: string, auth: Record<string, string>, clearCookie: string, changedTag?: string): Promise<Response> {
  const headers = new Headers({ Accept: "application/json", ...auth });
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

  if (changedTag && upstream.ok && request.method !== "GET") {
    // An administrator changed a network: its landing page must show it now.
    revalidateTag(changedTag, { expire: 0 });
  }

  if (upstream.status === 401) {
    // Token expired or revoked: drop the cookie so the app shows the sign-in page.
    response.headers.append("Set-Cookie", `${clearCookie}=; Path=/; Max-Age=0; HttpOnly; SameSite=Lax`);
  }

  return response;
}

export function noNetwork(): Response {
  return Response.json({ message: "This community does not exist.", code: "network_not_found" }, { status: 404 });
}

export function forbidden(): Response {
  return Response.json({ message: "This request came from another site and was blocked." }, { status: 403 });
}

export function unreachable(): Response {
  return Response.json({ message: "The service is not responding. Try again in a moment." }, { status: 502 });
}
