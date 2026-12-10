import "server-only";

import { redirect } from "next/navigation";
import { ApiError, api, getMe } from "@/lib/api";

/** The business's team: its administrators and operators. Everyone else goes back to the feed. */
export async function requireStaff() {
  const me = await getMe();
  if (me.role !== "network_admin" && me.role !== "operator") {
    redirect("/home");
  }
  return me;
}

/** Only this community's administrators. An operator is sent to what they can do. */
export async function requireAdmin() {
  const me = await requireStaff();
  if (me.role !== "network_admin") {
    redirect("/admin/activity");
  }
  return me;
}

async function call<T>(path: string): Promise<T> {
  try {
    return await api<T>(`/manage${path}`);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) {
      redirect("/home");
    }
    throw error;
  }
}

/** A call to the administrators' part of the API. The API checks the role again itself. */
export async function manage<T>(path: string): Promise<T> {
  await requireAdmin();
  return call<T>(path);
}

/** A call to the part of the API open to the whole team. */
export async function staff<T>(path: string): Promise<T> {
  await requireStaff();
  return call<T>(path);
}
