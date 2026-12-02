"use client";

import Link from "next/link";
import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { PasswordField } from "@/components/password-field";
import { Button, buttonClass, FormError, linkClass } from "@/components/ui";

export function ResetForm({ token }: { token: string }) {
  const [pending, setPending] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (done) {
    return (
      <div className="space-y-4">
        <p role="status" className="rounded-xl bg-ink/[0.05] px-4 py-3 text-ink">
          Your password is set. You have been signed out everywhere else.
        </p>
        <Link href="/login" className={buttonClass("primary", "lg", "w-full")}>
          Sign in
        </Link>
      </div>
    );
  }

  if (token.length !== 64) {
    return (
      <p className="text-ink-2">
        This link is incomplete. Open the link from your email again, or{" "}
        <Link href="/forgot-password" className={linkClass}>
          ask for a new one
        </Link>
        .
      </p>
    );
  }

  return (
    <form
      className="space-y-4"
      onSubmit={async (event) => {
        event.preventDefault();
        setPending(true);
        setError(null);
        try {
          await request("/api/session/reset-password", { method: "POST", body: { token, password: new FormData(event.currentTarget).get("password") } });
          setDone(true);
        } catch (caught) {
          const failure = caught instanceof RequestError ? caught : null;
          setError(failure?.field("token") ?? failure?.field("password") ?? failure?.message ?? "Couldn't set the password. Try again.");
          setPending(false);
        }
      }}
    >
      <PasswordField label="New password" name="password" autoComplete="new-password" minLength={8} required autoFocus />
      <FormError message={error} />
      <Button type="submit" variant="brand" size="lg" className="w-full" disabled={pending}>
        {pending ? "Saving…" : "Set password"}
      </Button>
    </form>
  );
}
