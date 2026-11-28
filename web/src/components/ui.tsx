import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode } from "react";
import { cx } from "@/lib/format";

type Variant = "primary" | "brand" | "outline" | "ghost" | "danger";

const VARIANTS: Record<Variant, string> = {
  primary: "bg-ink text-bg hover:opacity-85 active:opacity-75",
  /** The network's own colour. Used for the one main action on its landing page. */
  brand: "bg-accent text-accent-ink hover:opacity-90 active:opacity-80",
  outline: "border border-ink/15 text-ink hover:bg-ink/5 active:bg-ink/10",
  ghost: "text-ink hover:bg-ink/5 active:bg-ink/10",
  danger: "border border-danger/40 text-danger hover:bg-danger-soft",
};

export function buttonClass(variant: Variant = "primary", size: "sm" | "md" | "lg" = "md", extra = ""): string {
  return cx(
    "inline-flex select-none items-center justify-center gap-2 rounded-full font-bold transition-[background-color,opacity,border-color] duration-150",
    "disabled:opacity-45",
    size === "sm" && "h-8 px-4 text-[0.875rem]",
    size === "md" && "h-9 px-[18px] text-[0.9375rem]",
    size === "lg" && "h-[52px] px-8 text-[1.0625rem]",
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
      <label htmlFor={fieldId} className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
        {label}
      </label>
      <div
        className={cx(
          "flex h-[52px] items-center rounded-xl border bg-bg transition-[border-color,box-shadow] duration-150",
          "focus-within:border-link focus-within:shadow-[0_0_0_1px_var(--link)]",
          error ? "border-danger" : "border-ink/15",
        )}
      >
        {prefix ? <span className="pl-3.5 text-ink-3">{prefix}</span> : null}
        <input
          id={fieldId}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${fieldId}-error` : hint ? `${fieldId}-hint` : undefined}
          className={cx(
            "h-full w-full rounded-xl bg-transparent text-[1.0625rem] text-ink placeholder:text-ink-3 focus:outline-none",
            prefix ? "pl-1 pr-3.5" : "px-3.5",
          )}
          {...props}
        />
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

export function FormError({ message }: { message?: string | null }) {
  if (!message) return null;

  return (
    <p role="alert" className="rounded-xl bg-danger-soft px-3.5 py-2.5 text-[0.875rem] text-danger">
      {message}
    </p>
  );
}

export function EmptyState({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="mx-auto max-w-[360px] px-6 py-16">
      <p className="text-[1.9rem] font-extrabold leading-tight tracking-[-0.02em] text-ink">{title}</p>
      {children ? <div className="mt-2 text-ink-3">{children}</div> : null}
    </div>
  );
}

/** Text-style link used inside sentences and under lists. */
export const linkClass = "text-link hover:underline";
