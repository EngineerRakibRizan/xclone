"use client";

import { useState, type InputHTMLAttributes, type ReactNode } from "react";
import { Eye, EyeOff } from "lucide-react";
import { cx } from "@/lib/format";

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, "type"> & { label: string; error?: string; hint?: ReactNode; aside?: ReactNode };

/** A password box with a button to show what was typed. */
export function PasswordField({ label, error, hint, aside, id, className, ...props }: Props) {
  const [shown, setShown] = useState(false);
  const fieldId = id ?? props.name;

  return (
    <div className={className}>
      <div className="mb-1.5 flex items-baseline justify-between gap-4">
        <label htmlFor={fieldId} className="block text-[0.875rem] font-semibold text-ink">
          {label}
        </label>
        {aside ? <span className="text-[0.875rem]">{aside}</span> : null}
      </div>
      <div
        className={cx(
          "flex h-[52px] items-center rounded-xl border bg-bg transition-[border-color,box-shadow] duration-150",
          "focus-within:border-link focus-within:shadow-[0_0_0_1px_var(--link)]",
          error ? "border-danger" : "border-ink/15",
        )}
      >
        <input
          id={fieldId}
          type={shown ? "text" : "password"}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${fieldId}-error` : hint ? `${fieldId}-hint` : undefined}
          className="h-full w-full rounded-xl bg-transparent pl-3.5 pr-1 text-[1.0625rem] text-ink placeholder:text-ink-3 focus:outline-none"
          {...props}
        />
        <button
          type="button"
          onClick={() => setShown((current) => !current)}
          aria-label={shown ? "Hide password" : "Show password"}
          aria-pressed={shown}
          className="mr-1.5 flex size-10 shrink-0 items-center justify-center rounded-lg text-ink-3 transition-colors hover:bg-ink/[0.06] hover:text-ink"
        >
          {shown ? <EyeOff size={19} aria-hidden="true" /> : <Eye size={19} aria-hidden="true" />}
        </button>
      </div>
      {error ? (
        <p id={`${fieldId}-error`} className="mt-1.5 text-[0.875rem] text-danger">
          {error}
        </p>
      ) : hint ? (
        <p id={`${fieldId}-hint`} className="mt-1.5 text-[0.875rem] text-ink-3">
          {hint}
        </p>
      ) : null}
    </div>
  );
}
