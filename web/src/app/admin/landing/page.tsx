import { Suspense } from "react";
import type { Metadata } from "next";
import type { EditableNetwork } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { NetworkEditor } from "@/components/admin/network-editor";
import { manage } from "../guard";

export const metadata: Metadata = { title: "Landing page" };

export default function AdminLandingPage() {
  return (
    <>
      <PageHead title="Landing page" description="What visitors see before they sign in: the design, your text, your colour and your images." />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Editor />
      </Suspense>
    </>
  );
}

async function Editor() {
  const { data } = await manage<{ data: EditableNetwork }>("/network");

  return <NetworkEditor scope={{ mode: "network" }} initial={data} previewUrl="/?preview=1" />;
}
