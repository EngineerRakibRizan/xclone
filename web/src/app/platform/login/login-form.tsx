"use client";

import { useState } from "react";
import { hardNavigate } from "@/lib/browser";
import { request, RequestError } from "@/lib/client";
import { PasswordField } from "@/components/password-field";
import { Button, Field, FormError } from "@/components/ui";

export function PlatformLoginForm() {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function signIn(form: FormData) {
    setPending(true);
    setError(null);

    try {
      await request("/api/padmin-session/login", { method: "POST", body: { email: form.get("email"), password: form.get("password") } });
      hardNavigate("/");
    } catch (caught) {
      setError(caught instanceof RequestError ? (caught.field("email") ?? caught.message) : "Couldn't sign you in. Try again.");
      setPending(false);
    }
  }

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        signIn(new FormData(event.currentTarget));
      }}
    >
      <Field label="Email" name="email" type="email" autoComplete="username" required autoFocus />
      <PasswordField label="Password" name="password" autoComplete="current-password" required />
      <FormError message={error} />
      <Button type="submit" size="lg" className="w-full" disabled={pending}>
        {pending ? "Signing in…" : "Sign in"}
      </Button>
    </form>
  );
}
