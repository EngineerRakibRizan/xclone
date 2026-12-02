"use client";

import { useState } from "react";
import { hardNavigate } from "@/lib/browser";
import { request, RequestError } from "@/lib/client";
import type { Me } from "@/lib/types";
import Link from "next/link";
import { PasswordField } from "@/components/password-field";
import { Button, Field, FormError, linkClass } from "@/components/ui";

export function LoginForm() {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<RequestError | null>(null);

  async function signIn(formData: FormData) {
    setPending(true);
    setError(null);

    try {
      const { user } = await request<{ user: Me }>("/api/session/login", {
        method: "POST",
        body: { login: formData.get("login"), password: formData.get("password") },
      });
      hardNavigate(user.onboarded ? "/home" : "/welcome");
    } catch (caught) {
      setError(caught instanceof RequestError ? caught : new RequestError(0, "Couldn't sign you in. Try again."));
      setPending(false);
    }
  }

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        signIn(new FormData(event.currentTarget));
      }}
      className="space-y-4"
    >
      <Field label="Email or username" name="login" autoComplete="username" autoCapitalize="none" spellCheck={false} required autoFocus />
      <PasswordField
        label="Password"
        name="password"
        autoComplete="current-password"
        required
        aside={
          <Link href="/forgot-password" className={linkClass}>
            Forgot password?
          </Link>
        }
      />

      <FormError message={error ? (error.field("login") ?? error.message) : null} />

      <Button type="submit" variant="brand" size="lg" className="mt-2 w-full" disabled={pending}>
        {pending ? "Signing in…" : "Sign in"}
      </Button>
    </form>
  );
}
