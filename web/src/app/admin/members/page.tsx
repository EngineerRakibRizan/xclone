import { Suspense } from "react";
import type { Metadata } from "next";
import type { Member } from "@/lib/types";
import { plural } from "@/lib/format";
import { PageHead } from "@/components/admin/kit";
import { requireStaff, staff } from "../guard";
import { MemberRow } from "./member-row";

export const metadata: Metadata = { title: "Members" };

export default function AdminMembersPage({ searchParams }: PageProps<"/admin/members">) {
  return (
    <>
      <PageHead title="Members" description="The people who joined this community. Change a role, or suspend an account that breaks the rules." />
      <Suspense fallback={<div className="skeleton h-[420px] rounded-2xl" />}>
        <Members searchParams={searchParams} />
      </Suspense>
    </>
  );
}

async function Members({ searchParams }: { searchParams: PageProps<"/admin/members">["searchParams"] }) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : "";
  const me = await requireStaff();
  const { data, meta } = await staff<{ data: Member[]; meta: { total: number } }>(`/members?q=${encodeURIComponent(q)}`);

  return (
    <section aria-label="Members" className="rounded-2xl border border-line bg-bg">
      <form className="flex items-center gap-3 border-b border-line px-5 py-3">
        <input name="q" defaultValue={q} placeholder="Search by name, username or email" aria-label="Search members" className="h-10 w-full max-w-sm rounded-xl border border-ink/15 bg-bg px-3.5 text-ink placeholder:text-ink-3 focus:border-link focus:outline-none" />
        <span className="ml-auto shrink-0 text-[0.9375rem] text-ink-3">{plural(meta.total, "member")}</span>
      </form>
      {data.length === 0 ? (
        <p className="px-5 py-10 text-ink-2">Nobody matches that search.</p>
      ) : (
        <ul>
          {data.map((member) => (
            <MemberRow key={member.id} member={member} isSelf={member.id === me.id} canAssignRoles={me.role === "network_admin"} />
          ))}
        </ul>
      )}
      <p className="border-t border-line px-5 py-3 text-[0.875rem] text-ink-3">Only people who registered are listed. Automated profiles are not members.</p>
    </section>
  );
}
