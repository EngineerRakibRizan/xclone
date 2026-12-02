import "server-only";

import { cookies, headers } from "next/headers";
import { notFound, redirect } from "next/navigation";
import { ADMIN_COOKIE } from "./config";
import { isAdminHost, requestHost } from "./host";

const API_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

/**
 * Server-side call to the API as the signed-in platform administrator.
 * Refuses to run for any address other than the dashboard's own.
 */
export async function adminApi<T>(path: string): Promise<T> {
  if (!isAdminHost(requestHost(await headers()))) {
    notFound();
  }

  const token = (await cookies()).get(ADMIN_COOKIE)?.value;
  if (!token) {
    redirect("/login");
  }

  const response = await fetch(`${API_URL}/api/admin/v1${path}`, {
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    cache: "no-store",
  });

  if (response.status === 401) {
    redirect("/login");
  }
  if (response.status === 404) {
    notFound();
  }
  if (!response.ok) {
    throw new Error(`The dashboard API answered ${response.status}.`);
  }

  return (await response.json()) as T;
}
