"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { Search } from "lucide-react";

/** Search box at the top of the right rail. Results open on Explore. */
export function RailSearch() {
  const router = useRouter();
  const [query, setQuery] = useState("");

  return (
    <form
      role="search"
      onSubmit={(event) => {
        event.preventDefault();
        const term = query.trim();
        if (term.length >= 2) {
          router.push(`/explore?q=${encodeURIComponent(term)}`);
        }
      }}
      className="group flex h-11 items-center gap-3 rounded-full border border-transparent bg-surface px-4 transition-colors focus-within:border-link focus-within:bg-bg"
    >
      <Search size={17} className="shrink-0 text-ink-3 group-focus-within:text-link" aria-hidden="true" />
      <input
        type="search"
        value={query}
        onChange={(event) => setQuery(event.target.value)}
        placeholder="Search"
        aria-label="Search posts and accounts"
        className="h-full w-full bg-transparent text-ink placeholder:text-ink-3 focus:outline-none [&::-webkit-search-cancel-button]:hidden"
      />
    </form>
  );
}
