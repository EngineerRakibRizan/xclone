"use client";

import Link from "next/link";
import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { Button, buttonClass, FormError } from "@/components/ui";

/** Confirming takes a click, so mail scanners that open links do not use the link up. */
export function VerifyEmail({ token }: { token: string }) {
  const [state, setState] = useState<"ready" | "pending" | "done">("ready");
  const [error, setError] = useState<string | null>(null);

  if (state === "done") {
    return (
      <div className="space-y-4">
        <p role="status" className="rounded-xl bg-ink/[0.05] px-4 py-3 text-ink">
          Your email address is confirmed.
        </p>
        <Link href="/home" className={buttonClass("primary", "lg", "w-full")}>
          Go to your feed
        </Link>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <p className="text-ink-2">Confirm that this address belongs to you.</p>
      <FormError message={error} />
      <Button
        size="lg"
        className="w-full"
        disabled={state === "pending" || token.length !== 64}
        onClick={async () => {
          setState("pending");
          setError(null);
          try {
            await request("/api/session/verify-email", { method: "POST", body: { token } });
            setState("done");
          } catch (caught) {
            setError(caught instanceof RequestError ? (caught.field("token") ?? caught.message) : "Couldn't confirm the address. Try again.");
            setState("ready");
          }
        }}
      >
        {state === "pending" ? "Confirming…" : "Confirm email address"}
      </Button>
      {token.length !== 64 ? <p className="text-ink-3">This link is incomplete. Open the link from your email again.</p> : null}
    </div>
  );
}
