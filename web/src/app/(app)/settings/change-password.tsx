"use client";

import { useState } from "react";
import { x, RequestError } from "@/lib/client";
import { PasswordField } from "@/components/password-field";
import { Button, FormError } from "@/components/ui";

/** The signed-in account's own password. Other devices are signed out when it changes. */
export function ChangePassword() {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [done, setDone] = useState(false);
  const [failure, setFailure] = useState<RequestError | null>(null);

  if (!open) {
    return (
      <div className="flex flex-wrap items-center gap-3">
        <Button variant="outline" onClick={() => setOpen(true)}>
          Change password
        </Button>
        {done ? (
          <p role="status" className="text-ink-2">
            Password changed. Other devices were signed out.
          </p>
        ) : null}
      </div>
    );
  }

  async function save(form: FormData) {
    setPending(true);
    setFailure(null);
    try {
      await x("/me/password", { method: "PUT", body: { current_password: form.get("current_password"), password: form.get("password") } });
      setDone(true);
      setOpen(false);
    } catch (caught) {
      setFailure(caught instanceof RequestError ? caught : new RequestError(0, "The password was not changed. Try again."));
    } finally {
      setPending(false);
    }
  }

  return (
    <form
      className="max-w-sm space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        save(new FormData(event.currentTarget));
      }}
    >
      <PasswordField label="Current password" name="current_password" autoComplete="current-password" required error={failure?.field("current_password")} />
      <PasswordField label="New password" name="password" autoComplete="new-password" required minLength={8} hint="At least 8 characters." error={failure?.field("password")} />
      {failure && Object.keys(failure.errors).length === 0 ? <FormError message={failure.message} /> : null}
      <div className="flex gap-3">
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : "Save password"}
        </Button>
        <Button variant="ghost" onClick={() => setOpen(false)} disabled={pending}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
