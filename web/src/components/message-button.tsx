"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { Mail } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import { buttonClass } from "./ui";

/** Opens the private conversation with this account, starting it if there is none yet. */
export function MessageButton({ username }: { username: string }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function open() {
    setBusy(true);
    setProblem(null);
    try {
      const { data } = await x<{ data: { id: number } }>("/conversations", { method: "POST", body: { username } });
      router.push(`/messages/${data.id}`);
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setProblem((failure && Object.values(failure.errors)[0]?.[0]) || "This account cannot be messaged right now.");
      setBusy(false);
    }
  }

  return (
    <span className="relative">
      <button type="button" onClick={open} disabled={busy} aria-label="Send a message" title="Send a message" className={buttonClass("outline", "md", "!w-10 !px-0")}>
        <Mail size={18} aria-hidden="true" />
      </button>
      {problem ? (
        <span role="alert" className="absolute right-0 top-full z-10 mt-2 w-64 rounded-xl bg-ink px-3 py-2 text-[0.875rem] text-bg shadow-pop">
          {problem}
        </span>
      ) : null}
    </span>
  );
}
