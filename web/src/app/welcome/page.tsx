import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { api, getMe } from "@/lib/api";
import type { Interest } from "@/lib/types";
import { AuthShell } from "@/components/auth-shell";
import { RowSkeletons } from "@/components/skeletons";
import { Onboarding } from "./onboarding";

export const metadata: Metadata = { title: "Welcome" };

export default function WelcomePage() {
  return (
    <Suspense
      fallback={
        <AuthShell title="Setting things up" wide>
          <RowSkeletons count={4} />
        </AuthShell>
      }
    >
      <Welcome />
    </Suspense>
  );
}

async function Welcome() {
  const [me, interests] = await Promise.all([getMe(), api<{ data: Interest[] }>("/interests")]);

  if (me.onboarded) {
    redirect("/home");
  }

  return <Onboarding me={me} interests={interests.data} />;
}
