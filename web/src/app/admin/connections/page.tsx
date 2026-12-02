import { Suspense } from "react";
import type { Metadata } from "next";
import type { EditableNetwork } from "@/lib/types";
import { manage } from "../guard";
import { ConnectionsForm } from "./connections-form";

export const metadata: Metadata = { title: "AI and email" };

export default function AdminConnectionsPage() {
  return (
    <Suspense fallback={<div className="skeleton h-[420px] rounded-2xl" />}>
      <Connections />
    </Suspense>
  );
}

async function Connections() {
  const { data } = await manage<{ data: EditableNetwork }>("/network");

  return <ConnectionsForm initial={data.integrations} />;
}
