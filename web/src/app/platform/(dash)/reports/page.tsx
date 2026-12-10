import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import { PageHead } from "@/components/admin/kit";
import { EscalatedReports, type Escalated } from "./reports";

export const metadata: Metadata = { title: "Reports" };

export default function ReportsPage() {
  return (
    <>
      <PageHead
        title="Reports"
        description="Posts by shared profiles that a business asked to have removed. A shared profile's post is seen in every network, so only you can take it down."
      />
      <Suspense fallback={<div className="skeleton h-[320px] rounded-2xl" />}>
        <Loaded />
      </Suspense>
    </>
  );
}

async function Loaded() {
  const { data } = await adminApi<{ data: Escalated[] }>("/reports");
  return <EscalatedReports initial={data} />;
}
