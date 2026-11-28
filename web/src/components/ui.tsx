import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode } from "react";
import { cx } from "@/lib/format";

type Variant = "primary" | "solid" | "outline" | "ghost" | "danger";

const VARIANTS: Record<Variant, string> = {
  primary: "bg-accent text-accent-ink hover:bg-accent-hover",
  solid: "bg-ink text-bg hover:opacity-90",
  outline: "border border-line text-ink hover:bg-surface",
  ghost: "text-ink hover:bg-surface",
  danger: "border border-line text-danger hover:bg-danger-soft",
};

export function buttonClass(variant: Variant = "primary", size: "sm" | "md" | "lg" = "md", extra = ""): string {
  return cx(
    "inline-flex items-center justify-center gap-2 rounded-full font-semibold transition-colors",
    "disabled:cursor-not-allowed disabled:opacity-50",
    size === "sm" && "h-8 px-4 text-sm",
    size === "md" && "h-10 px-5 text-[0.95rem]",
    size === "lg" && "h-12 px-6 text-base",
    VARIANTS[variant],
    extra,
  );
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: Variant;
  size?: "sm" | "md" | "lg";
};

export function Button({ variant, size, className, type = "button", ...props }: ButtonProps) {
  return <button type={type} className={buttonClass(variant, size, className)} {...props} />;
}

type FieldProps = InputHTMLAttributes<HTMLInputElement> & {
  label: string;
  error?: string;
  hint?: ReactNode;
  prefix?: string;
};

export function Field({ label, error, hint, prefix, id, className, ...props }: FieldProps) {
  const fieldId = id ?? props.name;

  return (
    <div className={className}>
      <label htmlFor={fieldId} className="mb-1.5 block text-sm font-medium text-ink">
        {label}
      </label>
      <div
        className={cx(
          "flex h-12 items-center rounded-xl border bg-bg transition-colors focus-within:border-ink",
          error ? "border-danger" : "border-line",
        )}
      >
        {prefix ? <span className="pl-3.5 text-ink-3">{prefix}</span> : null}
        <input
          id={fieldId}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${fieldId}-error` : hint ? `${fieldId}-hint` : undefined}
          className={cx(
            "h-full w-full rounded-xl bg-transparent text-ink placeholder:text-ink-3 focus:outline-none",
            prefix ? "pl-1 pr-3.5" : "px-3.5",
          )}
          {...props}
        />
      </div>
      {error ? (
        <p id={`${fieldId}-error`} className="mt-1.5 text-sm text-danger">
          {error}
        </p>
      ) : hint ? (
        <p id={`${fieldId}-hint`} className="mt-1.5 text-sm text-ink-3">
          {hint}
        </p>
      ) : null}
    </div>
  );
}

export function FormError({ message }: { message?: string | null }) {
  if (!message) return null;

  return (
    <p role="alert" className="rounded-xl bg-danger-soft px-3.5 py-2.5 text-sm text-danger">
      {message}
    </p>
  );
}

export function EmptyState({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="px-6 py-14 text-center">
      <p className="text-lg font-semibold text-ink">{title}</p>
      {children ? <div className="mx-auto mt-1.5 max-w-sm text-ink-2">{children}</div> : null}
    </div>
  );
}
