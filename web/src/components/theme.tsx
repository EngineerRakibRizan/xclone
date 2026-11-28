"use client";

import { useSyncExternalStore } from "react";
import { cx } from "@/lib/format";

const THEMES = [
  { value: "light", label: "Light", swatch: "#ffffff" },
  { value: "dim", label: "Dim", swatch: "#18212f" },
  { value: "dark", label: "Dark", swatch: "#070c16" },
] as const;

type Theme = (typeof THEMES)[number]["value"];

const STORAGE_KEY = "xc-theme";

/**
 * Runs before first paint (inlined in <head>) so the saved theme applies
 * without a flash. With nothing saved, it follows the device setting.
 */
export const themeScript = `(function(){try{var t=localStorage.getItem('${STORAGE_KEY}');if(t!=='light'&&t!=='dim'&&t!=='dark'){t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}document.documentElement.dataset.theme=t}catch(e){}})()`;

// The current theme lives on <html data-theme>. These let React read it.
function subscribe(onChange: () => void): () => void {
  const observer = new MutationObserver(onChange);
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] });
  return () => observer.disconnect();
}

const readTheme = (): Theme => (document.documentElement.dataset.theme as Theme | undefined) ?? "light";
const readThemeOnServer = (): Theme | null => null;

function applyTheme(theme: Theme): void {
  document.documentElement.dataset.theme = theme;
  try {
    localStorage.setItem(STORAGE_KEY, theme);
  } catch {
    // Private browsing can block storage; the theme still applies for this visit.
  }
}

export function ThemePicker() {
  const theme = useSyncExternalStore(subscribe, readTheme, readThemeOnServer);

  return (
    <div role="radiogroup" aria-label="Theme" className="grid grid-cols-3 gap-3">
      {THEMES.map((option) => (
        <button
          key={option.value}
          type="button"
          role="radio"
          aria-checked={theme === option.value}
          onClick={() => applyTheme(option.value)}
          className={cx(
            "flex h-14 items-center gap-3 rounded-xl border px-4 text-left font-medium transition-colors",
            theme === option.value ? "border-ink" : "border-line hover:bg-surface",
          )}
        >
          <span className="size-5 rounded-full border border-line" style={{ background: option.swatch }} aria-hidden="true" />
          {option.label}
        </button>
      ))}
    </div>
  );
}
