import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import type { WritingSettings } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { WritingNotesEditor } from "@/components/admin/writing-notes";

export const metadata: Metadata = { title: "Writing" };

export default function WritingPage() {
  return (
    <>
      <PageHead
        title="Writing"
        description="How automated profiles sound. Notes here apply in every network; open a network to give it a voice of its own."
      />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Loaded />
      </Suspense>
    </>
  );
}

async function Loaded() {
  const { data } = await adminApi<{ data: WritingSettings }>("/writing");
  return <WritingNotesEditor initial={data} />;
}
