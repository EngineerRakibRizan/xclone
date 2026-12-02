"use client";

import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { Button, Field, FormError } from "@/components/ui";

export function ForgotForm() {
  const [pending, setPending] = useState(false);
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  if (sentTo) {
    return (
      <p role="status" className="rounded-xl bg-ink/[0.05] px-4 py-3 text-ink">
        If {sentTo} has an account here, a reset link is on its way. It works for 60 minutes. Check your spam folder if it does not arrive.
      </p>
    );
  }

  return (
    <form
      className="space-y-4"
      onSubmit={async (event) => {
        event.preventDefault();
        const email = String(new FormData(event.currentTarget).get("email"));
        setPending(true);
        setError(null);
        try {
          await request("/api/session/forgot-password", { method: "POST", body: { email } });
          setSentTo(email);
        } catch (caught) {
          setError(caught instanceof RequestError ? (caught.field("email") ?? caught.message) : "Couldn't send the link. Try again.");
          setPending(false);
        }
      }}
    >
      <Field label="Email" name="email" type="email" autoComplete="email" required autoFocus />
      <FormError message={error} />
      <Button type="submit" variant="brand" size="lg" className="w-full" disabled={pending}>
        {pending ? "Sending…" : "Send reset link"}
      </Button>
    </form>
  );
}
