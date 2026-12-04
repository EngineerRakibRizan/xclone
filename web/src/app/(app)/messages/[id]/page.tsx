import { Suspense } from "react";
import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { ApiError, api } from "@/lib/api";
import type { ConversationPage } from "@/lib/types";
import { RowSkeletons } from "@/components/skeletons";
import { Thread } from "./thread";

export const metadata: Metadata = { title: "Messages" };

export default function ConversationPageRoute({ params }: { params: Promise<{ id: string }> }) {
  return (
    <Suspense fallback={<RowSkeletons count={6} />}>
      <Loaded params={params} />
    </Suspense>
  );
}

async function Loaded({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  if (!/^\d+$/.test(id)) {
    notFound();
  }

  const page = await api<ConversationPage>(`/conversations/${id}`).catch((error: unknown) => {
    // Not a conversation of yours, or not one at all.
    if (error instanceof ApiError && error.status === 404) {
      notFound();
    }
    throw error;
  });

  return <Thread initial={page} />;
}
