import "server-only";

import { cache } from "react";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { SESSION_COOKIE } from "./config";
import { currentSlug } from "./network";
import type { Me } from "./types";

/** Base URL of the Laravel API, reachable from the Next.js server. */
export const API_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
  ) {
    super(message);
  }
}

/**
 * Server-side call to the API as the signed-in visitor. The session token
 * lives in an httpOnly cookie, so browser scripts never see it.
 */
export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token) {
    redirect("/login");
  }

  const network = await currentSlug();
  if (!network) {
    redirect("/");
  }

  const forwardedFor = (await headers()).get("x-forwarded-for");

  const response = await fetch(`${API_URL}/api/v1${path}`, {
    ...init,
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
      "X-Network": network,
      ...(forwardedFor ? { "X-Forwarded-For": forwardedFor } : {}),
      ...init.headers,
    },
  });

  if (response.status === 401) {
    // The token expired or was revoked. /logout clears the cookie.
    redirect("/api/session/logout");
  }

  if (!response.ok) {
    const body = await response.json().catch(() => null);
    if (body?.code === "network_suspended" || body?.code === "network_not_found") {
      redirect("/unavailable");
    }
    throw new ApiError(response.status, body?.message ?? "Something went wrong.");
  }

  return response.json() as Promise<T>;
}

/** The signed-in account. Deduplicated within one request. */
export const getMe = cache(async (): Promise<Me> => {
  const { data } = await api<{ data: Me }>("/me");
  return data;
});
