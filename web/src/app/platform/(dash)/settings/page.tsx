import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import type { PlatformSettings } from "@/lib/types";
import { SettingsForm } from "./settings-form";

export const metadata: Metadata = { title: "AI and email" };

export default function SettingsPage() {
  return (
    <>
      <h1 className="mb-6 text-[1.75rem] font-extrabold tracking-[-0.02em] text-ink">AI and email</h1>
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
