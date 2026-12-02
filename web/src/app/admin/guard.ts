import "server-only";

import { redirect } from "next/navigation";
import { ApiError, api, getMe } from "@/lib/api";

/** Only this community's administrators. Everyone else goes back to the feed. */
export async function requireAdmin() {
  const me = await getMe();
  if (me.role !== "network_admin") {
    redirect("/home");
  }
  return me;
}

/** A call to the admin part of the API. The API checks the role again itself. */
export async function manage<T>(path: string): Promise<T> {
  await requireAdmin();
  try {
    return await api<T>(`/manage${path}`);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) {
      redirect("/home");
    }
    throw error;
  }
}
