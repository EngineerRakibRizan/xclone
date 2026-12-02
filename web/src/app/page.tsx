import { Suspense } from "react";
import { Logo } from "@/components/logo";
import { NetworkProblem, StatusScreen } from "@/components/status-screen";
import { PLATFORM } from "@/lib/config";
import { getNetwork } from "@/lib/network";
import type { LandingTemplate } from "@/lib/types";
import { TEMPLATES } from "@/landing/catalog";
import { LandingPage } from "@/landing";

export default function StartPage({ searchParams }: PageProps<"/">) {
  return (
    <Suspense fallback={<div className="min-h-dvh" />}>
      <Start searchParams={searchParams} />
    </Suspense>
  );
}

/** ?design=name shows another design without saving it, for comparing them. */
async function previewFor(searchParams: PageProps<"/">["searchParams"]): Promise<LandingTemplate | undefined> {
  const { design } = await searchParams;
  return TEMPLATES.find((template) => template.id === design)?.id;
}

async function Start({ searchParams }: { searchParams: PageProps<"/">["searchParams"] }) {
  const result = await getNetwork();

  if (result.state === "ok") {
    return <LandingPage network={result.network} preview={await previewFor(searchParams)} />;
  }

  if (result.state === "none") {
    return (
      <StatusScreen mark={<Logo />} title={`${PLATFORM} hosts branded communities`}>
        Each business has its own address, such as yourbusiness.socielbar.com. Open your community&rsquo;s address to sign in or join.
      </StatusScreen>
    );
  }

  return <NetworkProblem state={result.state} />;
}
