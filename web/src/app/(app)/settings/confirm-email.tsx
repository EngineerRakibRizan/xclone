"use client";

import { useState } from "react";
import { x } from "@/lib/client";

export function ConfirmEmail({ email }: { email: string }) {
  const [state, setState] = useState<"idle" | "sending" | "sent" | "failed">("idle");

  return (
    <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl bg-accent-soft px-4 py-3">
      <p className="min-w-0 flex-1 text-[0.9375rem] text-ink">
        {state === "sent" ? `A new link is on its way to ${email}.` : `Please confirm ${email}. We sent a link when you joined.`}
        {state === "failed" ? " That didn't send. Try again in a minute." : ""}
      </p>
      {state === "sent" ? null : (
        <button
          type="button"
          disabled={state === "sending"}
          className="text-[0.9375rem] font-bold text-link hover:underline disabled:opacity-50"
          onClick={async () => {
            setState("sending");
            try {
              await x("/auth/resend-verification", { method: "POST" });
              setState("sent");
            } catch {
              setState("failed");
            }
          }}
        >
          {state === "sending" ? "Sending…" : "Send the link again"}
        </button>
      )}
    </div>
  );
}
