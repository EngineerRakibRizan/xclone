"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { Plus } from "lucide-react";
import { request, RequestError } from "@/lib/client";
import type { AdminNetwork } from "@/lib/types";
import { TEMPLATES } from "@/landing/catalog";
import { Input, Notice, Panel, Select } from "@/components/admin/kit";
import { Button } from "@/components/ui";

/** Name and logo in, working network out. Everything else is optional. */
export function CreateNetwork({ startOpen, networks }: { startOpen: boolean; networks: { id: number; name: string }[] }) {
  const router = useRouter();
  const [open, setOpen] = useState(startOpen);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!open) {
    return (
      <Button onClick={() => setOpen(true)}>
        <Plus size={18} aria-hidden="true" /> New network
      </Button>
    );
  }

  async function create(form: FormData) {
    setPending(true);
    setError(null);

    // Leave out anything the owner did not fill in.
    for (const [key, value] of [...form.entries()]) {
      if (value === "" || (value instanceof File && value.size === 0)) form.delete(key);
    }

    try {
      const { data } = await request<{ data: AdminNetwork }>("/api/padmin/networks", { method: "POST", body: form });
      router.push(`/networks/${data.id}`);
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setError((failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "The network was not created. Try again.");
      setPending(false);
    }
  }

  return (
    <Panel title="New network" description="Only the business name is needed. The network is live as soon as you create it, with a full feed.">
      <form
        className="grid gap-4 sm:grid-cols-2"
        onSubmit={(event) => {
          event.preventDefault();
          create(new FormData(event.currentTarget));
        }}
      >
        <Input label="Business name" name="name" required minLength={2} maxLength={80} placeholder="XYZ Trading" autoFocus />
        <Input label="Address" name="slug" maxLength={40} pattern="[a-z0-9][a-z0-9\-]{1,38}[a-z0-9]" placeholder="Made from the name" hint="Lowercase letters, numbers and hyphens. Leave empty to have it made for you." />
        <Labelled />
        <Select label="Landing page design" name="landing_template" defaultValue="classic">
          {TEMPLATES.map((template) => (
            <option key={template.id} value={template.id}>
              {template.name}: {template.blurb}
            </option>
          ))}
        </Select>
        <Input label="Administrator's email" name="admin_email" type="email" placeholder="owner@business.com" hint="Optional. The business owner who will run this network." />
        <Input label="Administrator's name" name="admin_name" maxLength={50} />
        <div className="sm:col-span-2">
          <Input label="Administrator's password" name="admin_password" type="text" minLength={8} maxLength={200} autoComplete="off" hint="Optional, at least 8 characters. Set one and they can sign in straight away; leave it empty and they are emailed a link to choose their own. You can change it later under Team." />
        </div>
        {networks.length > 0 ? (
          <div className="sm:col-span-2">
            <Select
              label="Start with profiles and posts from"
              name="copy_from"
              defaultValue=""
              hint="Optional. The new network gets its own copies of that network's automated profiles and everything they posted, so it does not start empty. Members are never copied."
            >
              <option value="">Nothing: start empty</option>
              {networks.map((network) => (
                <option key={network.id} value={network.id}>
                  {network.name}
                </option>
              ))}
            </Select>
          </div>
        ) : null}

        {error ? (
          <div className="sm:col-span-2">
            <Notice tone="bad">{error}</Notice>
          </div>
        ) : null}

        <div className="flex gap-3 sm:col-span-2">
          <Button type="submit" disabled={pending}>
            {pending ? "Creating…" : "Create network"}
          </Button>
          <Button variant="ghost" onClick={() => setOpen(false)} disabled={pending}>
            Cancel
          </Button>
        </div>
      </form>
    </Panel>
  );
}

function Labelled() {
  return (
    <div>
      <label htmlFor="new-logo" className="mb-1.5 block text-[0.875rem] font-semibold text-ink">
        Logo
      </label>
      <input id="new-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" className="block h-11 w-full rounded-xl border border-ink/15 px-2 py-2 text-[0.9375rem] text-ink-2 file:mr-3 file:rounded-full file:border-0 file:bg-ink/[0.08] file:px-3 file:py-1 file:text-[0.875rem] file:font-semibold file:text-ink" />
      <p className="mt-1.5 text-[0.8125rem] text-ink-3">Optional. PNG, JPEG or WebP up to 1 MB.</p>
    </div>
  );
}
