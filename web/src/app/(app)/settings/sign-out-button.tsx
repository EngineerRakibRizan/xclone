"use client";

import { useState } from "react";
import { hardNavigate } from "@/lib/browser";
import { request } from "@/lib/client";
import { Button } from "@/components/ui";

export function SignOutButton() {
  const [pending, setPending] = useState(false);

  async function signOut() {
    setPending(true);
    await request("/api/session/logout", { method: "POST" }).catch(() => null);
    hardNavigate("/login");
  }

  return (
    <Button variant="danger" onClick={signOut} disabled={pending}>
      {pending ? "Signing out…" : "Sign out"}
    </Button>
  );
}
