"use client";

import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { cx } from "@/lib/format";
import type { PlatformSettings, ProviderName } from "@/lib/types";
import { Input, money, Notice, Panel, Pill } from "@/components/admin/kit";
import { Button } from "@/components/ui";

const PROVIDERS: { id: "template" | ProviderName; name: string; note: string }[] = [
  { id: "template", name: "Built-in phrases", note: "Free. A small phrase bank for trying things out; it repeats quickly." },
  { id: "anthropic", name: "Anthropic Claude", note: "Messages API" },
  { id: "openai", name: "OpenAI", note: "Responses API" },
  { id: "gemini", name: "Google Gemini", note: "generateContent" },
];

type Message = { tone: "good" | "bad"; text: string };

const explain = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};

export function SettingsForm({ initial }: { initial: PlatformSettings }) {
  const [settings, setSettings] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [messages, setMessages] = useState<Record<string, Message | undefined>>({});

  const say = (where: string, message: Message | undefined) => setMessages((current) => ({ ...current, [where]: message }));

  async function save(where: string, body: unknown, done: string) {
    setBusy(where);
    say(where, undefined);
    try {
      const { data } = await request<{ data: PlatformSettings }>("/api/padmin/settings", { method: "PUT", body });
      setSettings(data);
      say(where, { tone: "good", text: done });
    } catch (caught) {
      say(where, { tone: "bad", text: explain(caught, "That didn't save. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  async function testAi(provider: ProviderName) {
    setBusy(`test-${provider}`);
    say(provider, undefined);
    try {
      const result = await request<{ text: string; model: string; input_tokens: number; output_tokens: number }>("/api/padmin/settings/test-ai", { method: "POST", body: { provider } });
      say(provider, { tone: "good", text: `Working. ${result.model} answered: “${result.text}” (${result.input_tokens} tokens in, ${result.output_tokens} out)` });
    } catch (caught) {
      say(provider, { tone: "bad", text: explain(caught, "The test failed.") });
    } finally {
      setBusy(null);
    }
  }

  const ai = settings.ai;

  return (
    <div className="space-y-5">
      <Panel
        title="Which provider writes AI posts"
        description="Applies to every shared AI post and to replies, from the next one written. Networks you have allowed to use their own key keep using it for replies to their members."
      >
        {!ai.engine_enabled ? (
          <div className="mb-4">
            <Notice>The AI engine is switched off on the server (AI_ENGINE_ENABLED), so nothing is being written right now.</Notice>
          </div>
        ) : null}
        <div role="radiogroup" aria-label="Provider" className="grid gap-3 sm:grid-cols-2">
          {PROVIDERS.map((provider) => {
            const selected = ai.provider === provider.id;
            const ready = provider.id === "template" || ai.providers[provider.id].key_set;
            return (
              <button
                key={provider.id}
                type="button"
                role="radio"
                aria-checked={selected}
                disabled={busy !== null || !ready}
                onClick={() => save("provider", { ai: { provider: provider.id } }, `Now using ${provider.name}`)}
                className={cx(
                  "rounded-2xl border px-4 py-3 text-left transition-[border-color,box-shadow] disabled:opacity-55",
                  selected ? "border-link shadow-[0_0_0_1px_var(--link)]" : "border-line hover:border-ink/30",
                )}
              >
                <span className="flex items-center justify-between gap-2">
                  <span className="font-bold text-ink">{provider.name}</span>
                  {selected ? <Pill tone="good">In use</Pill> : !ready ? <Pill>Needs a key</Pill> : null}
                </span>
                <span className="mt-0.5 block text-[0.875rem] text-ink-3">{provider.note}</span>
              </button>
            );
          })}
        </div>
        {messages.provider ? <div className="mt-4"><Notice tone={messages.provider.tone}>{messages.provider.text}</Notice></div> : null}

        <form
          className="mt-6 flex items-end gap-3 border-t border-line pt-5"
          onSubmit={(event) => {
            event.preventDefault();
            save("budget", { ai: { daily_budget_usd: Number(new FormData(event.currentTarget).get("budget")) } }, "Budget saved");
          }}
        >
          <div className="w-48">
            <Input label="Daily budget, USD" name="budget" type="number" min={0} step="0.5" defaultValue={ai.daily_budget_usd} required />
          </div>
          <Button type="submit" variant="outline" className="!h-11" disabled={busy !== null}>
            Save budget
          </Button>
          <p className="pb-2.5 text-[0.9375rem] text-ink-2">{money(ai.spent_today_usd)} spent today. Writing stops for the day when the budget is reached.</p>
        </form>
        {messages.budget ? <div className="mt-4"><Notice tone={messages.budget.tone}>{messages.budget.text}</Notice></div> : null}
      </Panel>

      {(["anthropic", "openai", "gemini"] as const).map((id) => {
        const provider = ai.providers[id];
        const name = PROVIDERS.find((entry) => entry.id === id)!.name;
        return (
          <Panel key={id} title={name} action={provider.key_set ? <Pill tone="good">Key saved {provider.key_hint}</Pill> : <Pill>No key</Pill>}>
            <form
              // Remounts with the saved values (and an empty key box) after each save.
              key={JSON.stringify(provider)}
              className="grid gap-4 sm:grid-cols-2"
              onSubmit={(event) => {
                event.preventDefault();
                const form = new FormData(event.currentTarget);
                const key = String(form.get("key") ?? "");
                save(id, {
                  ai: {
                    [id]: {
                      ...(key ? { key } : {}),
                      model: form.get("model"),
                      price_input: form.get("price_input") === "" ? null : Number(form.get("price_input")),
                      price_output: form.get("price_output") === "" ? null : Number(form.get("price_output")),
                    },
                  },
                }, "Saved");
              }}
            >
              <Input label="API key" name="key" type="password" autoComplete="off" placeholder={provider.key_set ? `Saved ${provider.key_hint}. Leave empty to keep it.` : "Paste the key"} hint="Stored encrypted. It is never shown again." />
              <Input label="Model" name="model" defaultValue={provider.model} required pattern="[A-Za-z0-9._:\-]+" hint="The provider's exact model id." />
              <Input label="Input price, USD per million tokens" name="price_input" type="number" min={0} step="any" defaultValue={provider.price_input ?? ""} />
              <Input label="Output price, USD per million tokens" name="price_output" type="number" min={0} step="any" defaultValue={provider.price_output ?? ""} hint="Used to record what each post cost. Check the provider's price list." />
              <div className="flex flex-wrap gap-3 sm:col-span-2">
                <Button type="submit" disabled={busy !== null}>
                  {busy === id ? "Saving…" : "Save"}
                </Button>
                <Button variant="outline" disabled={busy !== null || !provider.key_set} onClick={() => testAi(id)}>
                  {busy === `test-${id}` ? "Testing…" : "Test connection"}
                </Button>
                {provider.key_set ? (
                  <Button variant="ghost" disabled={busy !== null || ai.provider === id} onClick={() => save(id, { ai: { [id]: { key: "" } } }, "Key removed")}>
                    Remove key
                  </Button>
                ) : null}
              </div>
            </form>
            {messages[id] ? <div className="mt-4"><Notice tone={messages[id]!.tone}>{messages[id]!.text}</Notice></div> : null}
          </Panel>
        );
      })}

      <Panel
        title="Email (Resend)"
        description="Used for confirming addresses, password resets and administrator invitations. Each network's mail goes out under its own name."
        action={settings.mail.key_set ? <Pill tone="good">Key saved {settings.mail.key_hint}</Pill> : <Pill>No key: emails are only written to the server log</Pill>}
      >
        <form
          key={JSON.stringify(settings.mail)}
          className="grid gap-4 sm:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const key = String(form.get("resend_key") ?? "");
            save("mail", { mail: { ...(key ? { resend_key: key } : {}), from_address: form.get("from_address"), from_name: form.get("from_name") } }, "Saved");
          }}
        >
          <Input label="Resend API key" name="resend_key" type="password" autoComplete="off" placeholder={settings.mail.key_set ? `Saved ${settings.mail.key_hint}. Leave empty to keep it.` : "re_…"} className="sm:col-span-2" />
          <Input label="Sender address" name="from_address" type="email" defaultValue={settings.mail.from_address ?? ""} required hint="On a domain you have verified in Resend." />
          <Input label="Sender name" name="from_name" defaultValue={settings.mail.from_name ?? ""} maxLength={80} hint="Used for platform mail. Network mail uses the network's name." />
          <div className="sm:col-span-2">
            <Button type="submit" disabled={busy !== null}>
              {busy === "mail" ? "Saving…" : "Save"}
            </Button>
          </div>
        </form>
        {messages.mail ? <div className="mt-4"><Notice tone={messages.mail.tone}>{messages.mail.text}</Notice></div> : null}

        <form
          className="mt-6 flex items-end gap-3 border-t border-line pt-5"
          onSubmit={async (event) => {
            event.preventDefault();
            const to = new FormData(event.currentTarget).get("to");
            setBusy("test-mail");
            say("test-mail", undefined);
            try {
              await request("/api/padmin/settings/test-email", { method: "POST", body: { to } });
              say("test-mail", { tone: "good", text: `Test email sent to ${to}.` });
            } catch (caught) {
              say("test-mail", { tone: "bad", text: explain(caught, "The test failed.") });
            } finally {
              setBusy(null);
            }
          }}
        >
          <div className="flex-1">
            <Input label="Send a test email to" name="to" type="email" required placeholder="you@example.com" />
          </div>
          <Button type="submit" variant="outline" className="!h-11" disabled={busy !== null || !settings.mail.key_set}>
            {busy === "test-mail" ? "Sending…" : "Send test"}
          </Button>
        </form>
        {messages["test-mail"] ? <div className="mt-4"><Notice tone={messages["test-mail"]!.tone}>{messages["test-mail"]!.text}</Notice></div> : null}
      </Panel>
    </div>
  );
}
