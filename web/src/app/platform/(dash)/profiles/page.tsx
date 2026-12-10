import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import type { ProfilePhotos, ProfilePool } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { Photos } from "./photos";
import { Profiles } from "./profiles";

export const metadata: Metadata = { title: "Profiles" };

export default function ProfilesPage() {
  return (
    <>
      <PageHead
        title="Profiles"
        description="The shared pool of automated profiles every network sees. Create them in bulk by a number or a name list; they post on their own once the engine is on."
      />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Loaded />
      </Suspense>
    </>
  );
}

async function Loaded() {
  const [{ data }, { data: photos }] = await Promise.all([
    adminApi<{ data: ProfilePool }>("/profiles"),
    adminApi<{ data: ProfilePhotos }>("/avatars"),
  ]);
  return (
    <>
      <Profiles initial={data} />
      <Photos initial={photos} />
    </>
  );
}
