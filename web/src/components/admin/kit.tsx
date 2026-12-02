import type { ReactNode, SelectHTMLAttributes, TextareaHTMLAttributes } from "react";
import { cx } from "@/lib/format";

/** Building blocks shared by the platform dashboard and the network admin panel. */

export function Panel({ title, description, action, children, id }: { title: string; description?: ReactNode; action?: ReactNode; children: ReactNode; id?: string }) {
  return (
    <section id={id} aria-label={title} className="rounded-2xl border border-line bg-bg">
      <header className="flex flex-wrap items-start justify-between gap-3 border-b border-line px-5 py-4">
        <div className="min-w-0">
          <h2 className="text-[1.0625rem] font-bold text-ink">{title}</h2>
          {description ? <p className="mt-0.5 max-w-[70ch] text-[0.9375rem] text-ink-2">{description}</p> : null}
        </div>
        {action}
      </header>
      <div className="px-5 py-5">{children}</div>
    </section>
  );
}

export function Stat({ label, value, note }: { label: string; value: ReactNode; note?: ReactNode }) {
  return (
    <div className="rounded-2xl border border-line px-5 py-4">
      <p className="text-[0.875rem] text-ink-2">{label}</p>
      <p className="mt-1 text-[1.75rem] font-extrabold leading-none tracking-[-0.02em] tabular-nums text-ink">{value}</p>
      {note ? <p className="mt-2 text-[0.8125rem] text-ink-3">{note}</p> : null}
    </div>
  );
}

export function Pill({ tone = "neutral", children }: { tone?: "neutral" | "good" | "bad" | "ai"; children: ReactNode }) {
  return (
    <span
      className={cx(
        "inline-flex h-6 items-center rounded-full px-2.5 text-[0.8125rem] font-semibold",
        tone === "neutral" && "bg-ink/[0.07] text-ink-2",
        tone === "good" && "bg-up/15 text-up",
        tone === "bad" && "bg-danger-soft text-danger",
        tone === "ai" && "bg-ai/15 text-ai",
      )}
    >
      {children}
    </span>
  );
}

export function Notice({ tone = "info", children }: { tone?: "info" | "good" | "bad"; children: ReactNode }) {
  return (
    <p
      role={tone === "bad" ? "alert" : "status"}
      className={cx(
        "rounded-xl px-3.5 py-2.5 text-[0.9375rem]",
        tone === "info" && "bg-ink/[0.05] text-ink-2",
        tone === "good" && "bg-up/12 text-ink",
        tone === "bad" && "bg-danger-soft text-danger",
      )}
    >
      {children}
    </p>
  );
}

const control =
  "w-full rounded-xl border border-ink/15 bg-bg px-3.5 text-[1rem] text-ink placeholder:text-ink-3 transition-[border-color,box-shadow] duration-150 focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none";

export function Labelled({ label, hint, htmlFor, children }: { label: string; hint?: ReactNode; htmlFor: string; children: ReactNode }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
        {label}
      </label>
      {children}
      {hint ? <p className="mt-1.5 text-[0.8125rem] text-ink-3">{hint}</p> : null}
    </div>
  );
}

export function Input({ label, hint, id, className, ...props }: React.InputHTMLAttributes<HTMLInputElement> & { label: string; hint?: ReactNode }) {
  const fieldId = id ?? props.name ?? label;
  return (
    <Labelled label={label} hint={hint} htmlFor={fieldId}>
      <input id={fieldId} className={cx(control, "h-11", className)} {...props} />
    </Labelled>
  );
}

export function TextArea({ label, hint, id, className, ...props }: TextareaHTMLAttributes<HTMLTextAreaElement> & { label: string; hint?: ReactNode }) {
  const fieldId = id ?? props.name ?? label;
  return (
    <Labelled label={label} hint={hint} htmlFor={fieldId}>
      <textarea id={fieldId} className={cx(control, "min-h-[96px] py-2.5 leading-relaxed", className)} {...props} />
    </Labelled>
  );
}

export function Select({ label, hint, id, className, children, ...props }: SelectHTMLAttributes<HTMLSelectElement> & { label: string; hint?: ReactNode }) {
  const fieldId = id ?? props.name ?? label;
  return (
    <Labelled label={label} hint={hint} htmlFor={fieldId}>
      <select id={fieldId} className={cx(control, "h-11 appearance-none pr-8", className)} {...props}>
        {children}
      </select>
    </Labelled>
  );
}

/** A switch with its explanation beside it. */
export function Toggle({ label, description, checked, onChange, disabled }: { label: string; description?: ReactNode; checked: boolean; onChange: (next: boolean) => void; disabled?: boolean }) {
  return (
    <label className={cx("flex cursor-pointer items-start gap-4", disabled && "cursor-default opacity-60")}>
      <span className="relative mt-0.5 inline-flex shrink-0">
        <input type="checkbox" role="switch" className="peer sr-only" checked={checked} disabled={disabled} onChange={(event) => onChange(event.target.checked)} />
        <span className="h-6 w-11 rounded-full bg-ink/20 transition-colors peer-checked:bg-up peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-link" />
        <span className="absolute left-0.5 top-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5" />
      </span>
      <span className="min-w-0">
        <span className="block font-semibold text-ink">{label}</span>
        {description ? <span className="mt-0.5 block text-[0.9375rem] text-ink-2">{description}</span> : null}
      </span>
    </label>
  );
}

export const money = (value: number) => `$${value.toFixed(value >= 100 ? 0 : 2)}`;
