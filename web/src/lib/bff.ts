import "server-only";

import type { NextRequest } from "next/server";
import { SESSION_COOKIE } from "./config";
import { requestHost, slugFromHost } from "./host";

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

export function noNetwork(): Response {
  return Response.json({ message: "This community does not exist.", code: "network_not_found" }, { status: 404 });
}

export function forbidden(): Response {
  return Response.json({ message: "This request came from another site and was blocked." }, { status: 403 });
}

export function unreachable(): Response {
  return Response.json({ message: "The service is not responding. Try again in a moment." }, { status: 502 });
}
