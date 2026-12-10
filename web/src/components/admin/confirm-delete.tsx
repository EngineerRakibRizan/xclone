"use client";

import { useState, type ReactNode } from "react";
import { Button } from "@/components/ui";

/**
 * A delete that cannot be undone: the button opens a field, and the word
 * shown has to be typed before the delete is sent.
 */
export function ConfirmDelete({
  title,
  detail,
  word,
  action,
  disabled,
  onConfirm,
}: {
  title: string;
  detail: ReactNode;
  /** What has to be typed to confirm. */
  word: string;
  /** The button's wording, such as "Delete all posts". */
  action: string;
  disabled?: boolean;
  onConfirm: (typed: string) => Promise<void>;
}) {
  const [open, setOpen] = useState(false);
  const [typed, setTyped] = useState("");
  const [busy, setBusy] = useState(false);
  const id = `confirm-${title.toLowerCase().replace(/[^a-z0-9]+/g, "-")}`;

  async function confirm(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    try {
      await onConfirm(typed.trim());
      setOpen(false);
      setTyped("");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 py-4 first:pt-0 last:pb-0">
      <div className="min-w-0 max-w-xl">
        <h3 className="font-semibold text-ink">{title}</h3>
        <p className="mt-0.5 text-[0.875rem] text-ink-2">{detail}</p>
      </div>
      {open ? (
        <form onSubmit={confirm} className="flex flex-wrap items-end gap-2">
          <label htmlFor={id} className="flex flex-col gap-1 text-[0.8125rem] font-semibold text-ink-2">
            Type “{word}” to confirm
            <input
              id={id}
              value={typed}
              onChange={(event) => setTyped(event.target.value)}
              autoComplete="off"
              autoFocus
              className="h-10 w-44 rounded-xl border border-ink/15 bg-bg px-3 font-normal text-ink focus:border-danger focus:outline-none"
            />
          </label>
          <Button type="submit" variant="danger" disabled={busy || typed.trim() !== word}>
            {busy ? "Deleting…" : action}
          </Button>
          <Button variant="ghost" disabled={busy} onClick={() => { setOpen(false); setTyped(""); }}>
            Cancel
          </Button>
        </form>
      ) : (
        <Button variant="outline" disabled={disabled} onClick={() => setOpen(true)}>
          {action}
        </Button>
      )}
    </div>
  );
}
