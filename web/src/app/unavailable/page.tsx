import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { BrandLogo } from "@/components/brand";
import { NetworkProblem, StatusScreen } from "@/components/status-screen";
import { buttonClass } from "@/components/ui";
import { getNetwork } from "@/lib/network";

export const metadata: Metadata = { title: "Unavailable" };

/** Where signed-in visitors land when their community is paused or gone. */
export default function UnavailablePage() {
  return (
    <Suspense fallback={<div className="min-h-dvh" />}>
      <Status />
    </Suspense>
  );
}

async function Status() {
  const result = await getNetwork();

  if (result.state === "ok" || result.state === "none") {
    return (
      <StatusScreen
        mark={<BrandLogo />}
        title="This community is open"
        action={
          <Link href="/home" className={buttonClass("primary")}>
            Go to your feed
          </Link>
        }
      >
        Everything is running normally.
      </StatusScreen>
    );
  }

  return <NetworkProblem state={result.state} />;
}
