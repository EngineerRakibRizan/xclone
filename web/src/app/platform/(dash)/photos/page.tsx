import { Suspense } from "react";
import type { Metadata } from "next";
import { adminApi } from "@/lib/admin-api";
import type { ProfilePhotos } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { Photos } from "./photos";

export const metadata: Metadata = { title: "Profile photos" };

export default function PhotosPage() {
  return (
    <>
      <PageHead
        title="Profile photos"
        description="Pictures for automated profiles. Upload your own and have them handed out at random, or have them generated. Switch between the two at any time."
      />
      <Suspense fallback={<div className="skeleton h-[520px] rounded-2xl" />}>
        <Loaded />
      </Suspense>
    </>
  );
}

async function Loaded() {
  const { data } = await adminApi<{ data: ProfilePhotos }>("/avatars");
  return <Photos initial={data} />;
}
