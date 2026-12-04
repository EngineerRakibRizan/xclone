import { Suspense } from "react";
import type { Metadata } from "next";
import { api } from "@/lib/api";
import type { ConversationSummary } from "@/lib/types";
import { RowSkeletons } from "@/components/skeletons";
import { ConversationList } from "./conversation-list";

export const metadata: Metadata = { title: "Messages" };

export default function MessagesPage() {
  return (
    <>
      <header className="sticky top-0 z-20 border-b border-line bg-bg/90 px-4 py-3 backdrop-blur-xl">
        <h1 className="text-[1.25rem] font-extrabold tracking-[-0.01em] text-ink">Messages</h1>
      </header>
      <Suspense fallback={<RowSkeletons count={5} />}>
        <Conversations />
      </Suspense>
    </>
  );
}

async function Conversations() {
  const { data } = await api<{ data: ConversationSummary[] }>("/conversations");
  return <ConversationList initial={data} />;
}
