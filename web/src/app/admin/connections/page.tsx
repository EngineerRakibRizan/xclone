import { Suspense } from "react";
import type { Metadata } from "next";
import type { EditableNetwork } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { manage } from "../guard";
import { ConnectionsForm } from "./connections-form";

export const metadata: Metadata = { title: "AI and email" };

export default function AdminConnectionsPage() {
  return (
    <>
      <PageHead title="AI and email" description="Your community uses the platform's AI provider and email account unless the platform owner lets you add your own." />
      <Suspense fallback={<div className="skeleton h-[420px] rounded-2xl" />}>
        <Connections />
      </Suspense>
    </>
  );
}

async function Connections() {
  const { data } = await manage<{ data: EditableNetwork }>("/network");

  return <ConnectionsForm initial={data.integrations} />;
}
