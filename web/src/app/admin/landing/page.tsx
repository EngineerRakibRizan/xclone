import { Suspense } from "react";
import type { Metadata } from "next";
import type { EditableNetwork } from "@/lib/types";
import { NetworkEditor } from "@/components/admin/network-editor";
import { manage } from "../guard";

export const metadata: Metadata = { title: "Landing page" };

export default function AdminLandingPage() {
  return (
    <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
      <Editor />
    </Suspense>
  );
}

async function Editor() {
  const { data } = await manage<{ data: EditableNetwork }>("/network");

  return <NetworkEditor scope={{ mode: "network" }} initial={data} previewUrl="/?preview=1" />;
}
