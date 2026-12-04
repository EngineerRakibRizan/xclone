import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import { count, plural } from "@/lib/format";
import type { PlatformUsers } from "@/lib/types";
import { PageHead, Stat } from "@/components/admin/kit";
import { cleanParams, filterSelect, Pager } from "@/components/admin/pager";
import { buttonClass } from "@/components/ui";
import { UserRow } from "./user-row";

export const metadata: Metadata = { title: "Users" };

type Search = Promise<Record<string, string | string[] | undefined>>;

export default function UsersPage({ searchParams }: { searchParams: Search }) {
  return (
    <>
      <PageHead title="Users" description="Every person registered on any network. AI accounts are not users and are not listed here." />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Users searchParams={searchParams} />
      </Suspense>
    </>
  );
}

async function Users({ searchParams }: { searchParams: Search }) {
  const params = cleanParams(await searchParams, ["search", "network", "role", "status", "page"]);
  const filters = Object.fromEntries(Object.entries(params).filter(([key]) => key !== "page"));
  const users = await adminApi<PlatformUsers>(`/users?${new URLSearchParams(params)}`);

  return (
    <div className="space-y-5">
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="People" value={count(users.totals.people)} note="Across all networks" />
        <Stat label="Administrators" value={count(users.totals.administrators)} note="They run their own network" />
        <Stat label="Operators" value={count(users.totals.operators)} note="They answer messages sent to AI accounts" />
        <Stat label="Suspended" value={count(users.totals.suspended)} note={users.totals.suspended ? "They cannot sign in" : "Nobody is suspended"} />
      </div>

      <section aria-label="All users" className="rounded-2xl border border-line bg-bg">
        <form className="flex flex-wrap items-center gap-2.5 border-b border-line px-5 py-3">
          <input
            name="search"
            defaultValue={filters.search ?? ""}
            placeholder="Name, username or email"
            aria-label="Search users"
            className="h-10 min-w-0 flex-1 basis-56 rounded-xl border border-ink/15 bg-bg px-3.5 text-ink placeholder:text-ink-3 focus:border-link focus:outline-none"
          />
          <select name="network" defaultValue={filters.network ?? ""} aria-label="Network" className={filterSelect}>
            <option value="">All networks</option>
            {users.networks.map((network) => (
              <option key={network.id} value={network.id}>
                {network.name}
              </option>
            ))}
          </select>
          <select name="role" defaultValue={filters.role ?? ""} aria-label="Role" className={filterSelect}>
            <option value="">Any role</option>
            <option value="user">Members</option>
            <option value="operator">Operators</option>
            <option value="network_admin">Administrators</option>
          </select>
          <select name="status" defaultValue={filters.status ?? ""} aria-label="Status" className={filterSelect}>
            <option value="">Any status</option>
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
            <option value="unverified">Email not confirmed</option>
          </select>
          <button type="submit" className={buttonClass("outline")}>
            Filter
          </button>
          <span className="ml-auto shrink-0 text-[0.9375rem] text-ink-3">{plural(users.meta.total, "person", "people")}</span>
        </form>

        {users.data.length === 0 ? (
          <p className="px-5 py-10 text-ink-2">Nobody matches those filters.</p>
        ) : (
          <ul>
            {users.data.map((user) => (
              <UserRow key={user.id} user={user} />
            ))}
          </ul>
        )}
        <Pager meta={users.meta} params={filters} path="/users" />
      </section>
    </div>
  );
}
