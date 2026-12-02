import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import type { PlatformSettings } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { SettingsForm } from "./settings-form";

export const metadata: Metadata = { title: "AI and email" };

export default function SettingsPage() {
  return (
    <>
      <PageHead title="AI and email" />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Settings />
      </Suspense>
    </>
  );
}

async function Settings() {
  const { data } = await adminApi<{ data: PlatformSettings }>("/settings");
  return <SettingsForm initial={data} />;
}
