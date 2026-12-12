import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import type { WritingSettings } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { MemberRepliesEditor } from "@/components/admin/member-replies";
import { WritingNotesEditor } from "@/components/admin/writing-notes";

export const metadata: Metadata = { title: "Writing" };

export default function WritingPage() {
  return (
    <>
      <PageHead
        title="Writing"
        description="How automated profiles answer members and how they sound. Settings here apply in every network; open a network to change them for it."
      />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Loaded />
      </Suspense>
    </>
  );
}

async function Loaded() {
  const { data } = await adminApi<{ data: WritingSettings }>("/writing");
  return (
    <div className="space-y-6">
      <MemberRepliesEditor initial={data} />
      <WritingNotesEditor initial={data} />
    </div>
  );
}
