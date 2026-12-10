"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { ExternalLink } from "lucide-react";
import { request, RequestError } from "@/lib/client";
import type { AdminNetwork } from "@/lib/types";
import { BrandTile } from "@/components/brand";
import { Notice, Panel, Pill, Toggle } from "@/components/admin/kit";
import { Button } from "@/components/ui";
import { Team } from "./team";

/** Status, permissions and administrators: the parts only the platform owner controls. */
export function NetworkControls({ network: initial }: { network: AdminNetwork }) {
  const router = useRouter();
  const [network, setNetwork] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);
  const base = `/api/padmin/networks/${network.id}`;

  async function run(done: string, call: () => Promise<{ data: AdminNetwork }>) {
    setBusy(true);
    setMessage(null);
    try {
      setNetwork((await call()).data);
      setMessage({ tone: "good", text: done });
      router.refresh();
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setMessage({ tone: "bad", text: (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "That didn't work. Try again." });
    } finally {
      setBusy(false);
      setConfirming(false);
    }
  }

  const active = network.status === "active";
  const keys = network.integrations;

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-center gap-4">
        <span style={{ ["--accent" as string]: network.accent_color, ["--accent-ink" as string]: "#fff" }}>
          <BrandTile brand={{ name: network.name, logoUrl: network.logo_url, logoRatio: network.logo_ratio, logoPlate: network.logo_plate }} size={52} />
        </span>
        <div className="min-w-0 flex-1">
          <h1 className="truncate text-[1.75rem] font-extrabold leading-tight tracking-[-0.02em] text-ink">{network.name}</h1>
          <a href={network.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 text-link hover:underline">
            {network.url.replace(/^https?:\/\//, "").replace(/\/$/, "")} <ExternalLink size={14} aria-hidden="true" />
          </a>
        </div>
        <Pill tone={active ? "good" : "bad"}>{active ? "Active" : "Suspended"}</Pill>
        {active ? (
          <Button
            variant="outline"
            disabled={busy}
            onClick={async () => {
              setMessage(null);
              // Opened straight away, so the browser does not treat it as a pop-up.
              const tab = window.open("", "_blank");
              try {
                const { data } = await request<{ data: { url: string } }>(`${base}/enter`, { method: "POST" });
                if (tab) tab.location.href = data.url;
                else window.location.href = data.url;
              } catch {
                tab?.close();
                setMessage({ tone: "bad", text: "Could not open the dashboard. Try again." });
              }
            }}
          >
            Open its dashboard
          </Button>
        ) : null}
        {active ? (
          confirming ? (
            <span className="flex items-center gap-2">
              <Button variant="danger" disabled={busy} onClick={() => run("Network suspended", () => request(`${base}/suspend`, { method: "POST" }))}>
                Suspend now
              </Button>
              <Button variant="ghost" disabled={busy} onClick={() => setConfirming(false)}>
                Cancel
              </Button>
            </span>
          ) : (
            <Button variant="outline" onClick={() => setConfirming(true)}>
              Suspend
            </Button>
          )
        ) : (
          <Button disabled={busy} onClick={() => run("Network reactivated", () => request(`${base}/reactivate`, { method: "POST" }))}>
            Reactivate
          </Button>
        )}
      </header>

      {confirming ? <Notice>Suspending closes the landing page, sign-in and the feed for everyone in this network. Accounts and posts are kept.</Notice> : null}
      {message ? <Notice tone={message.tone}>{message.text}</Notice> : null}

      <div className="grid gap-5 lg:grid-cols-2">
        <Panel title="Permissions" description="Without these, the network uses the platform's AI provider and email account.">
          <div className="space-y-5">
            <Toggle
              label="May use its own AI key"
              description={
                keys.ai_key_set
                  ? `Saved: ${keys.ai_provider}, key ${keys.ai_key_hint}. ${keys.ai_active ? "In use for replies to its members." : "Not in use."}`
                  : "The network's administrator can then add a provider and key. It pays for AI replies to its own members."
              }
              checked={keys.allow_own_ai_keys}
              disabled={busy}
              onChange={(next) => run(next ? "Own AI key allowed" : "Own AI key switched off", () => request(base, { method: "PATCH", body: { allow_own_ai_keys: next } }))}
            />
            <Toggle
              label="May use its own email account"
              description={
                keys.mail_key_set
                  ? `Saved: ${keys.mail_from_address}, key ${keys.mail_key_hint}. ${keys.mail_active ? "In use." : "Not in use."}`
                  : "The network's administrator can then add a Resend key and sender address."
              }
              checked={keys.allow_own_email_keys}
              disabled={busy}
              onChange={(next) => run(next ? "Own email account allowed" : "Own email account switched off", () => request(base, { method: "PATCH", body: { allow_own_email_keys: next } }))}
            />
          </div>
        </Panel>

        <Team networkId={network.id} />
      </div>
    </div>
  );
}
