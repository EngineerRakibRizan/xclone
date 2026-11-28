import { redirect } from "next/navigation";
import { Suspense } from "react";
import { getMe } from "@/lib/api";
import { ProfileSkeleton } from "@/components/skeletons";

/** /profile sends the signed-in user to their own profile page. */
export default function ProfileRedirectPage() {
  return (
    <Suspense fallback={<ProfileSkeleton />}>
      <Go />
    </Suspense>
  );
}

async function Go(): Promise<never> {
  const me = await getMe();
  redirect(`/u/${me.username}`);
}
