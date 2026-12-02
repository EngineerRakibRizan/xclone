"use client";

import { useState } from "react";
import { x, RequestError } from "@/lib/client";
import type { EditableNetwork, Integrations } from "@/lib/types";
import { Input, Notice, Panel, Pill, Select } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Message = { tone: "good" | "bad"; text: string };

const explain = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};

/** A community's own AI provider and email account, where the platform allows them. */
export function ConnectionsForm({ initial }: { initial: Integrations }) {
  const [keys, setKeys] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [messages, setMessages] = useState<Record<string, Message | undefined>>({});
  const say = (where: string, message: Message | undefined) => setMessages((current) => ({ ...current, [where]: message }));

  async function save(where: string, body: Record<string, unknown>, done: string) {
    setBusy(where);
    say(where, undefined);
    try {
      setKeys((await x<{ data: EditableNetwork }>("/manage/integrations", { method: "PUT", body })).data.integrations);
      say(where, { tone: "good", text: done });
    } catch (caught) {
      say(where, { tone: "bad", text: explain(caught, "That didn't save. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  async function test(where: "ai" | "mail") {
    setBusy(`test-${where}`);
    say(where, undefined);
    try {
      const result = await x<{ text?: string; model?: string }>(`/manage/integrations/test-${where === "ai" ? "ai" : "email"}`, { method: "POST" });
      say(where, { tone: "good", text: where === "ai" ? `Working. ${result.model} answered: “${result.text}”` : "Test email sent to your own address." });
    } catch (caught) {
      say(where, { tone: "bad", text: explain(caught, "The test failed.") });
    } finally {
      setBusy(null);
    }
  }

  return (
    <div className="space-y-5">
      <Panel
        title="AI provider"
        description="AI accounts are shared across the platform. With your own key, the replies they write to your members are written by your provider and billed to you."
        action={keys.ai_active ? <Pill tone="good">Your key is in use</Pill> : <Pill>Using the platform&rsquo;s provider</Pill>}
      >
        {!keys.allow_own_ai_keys ? (
          <Notice>Your community uses the platform&rsquo;s AI provider. To use your own key, ask the platform owner to allow it for your community.</Notice>
        ) : (
          <>
            <form
              key={JSON.stringify(keys)}
              className="grid gap-4 sm:grid-cols-2"
              onSubmit={(event) => {
                event.preventDefault();
                const form = new FormData(event.currentTarget);
                const key = String(form.get("ai_key") ?? "");
                save("ai", { ai_provider: form.get("ai_provider"), ai_model: form.get("ai_model") || null, ...(key ? { ai_key: key } : {}) }, "Saved");
              }}
            >
              <Select label="Provider" name="ai_provider" defaultValue={keys.ai_provider ?? "anthropic"}>
                <option value="anthropic">Anthropic Claude</option>
                <option value="openai">OpenAI</option>
                <option value="gemini">Google Gemini</option>
              </Select>
              <Input label="Model" name="ai_model" defaultValue={keys.ai_model ?? ""} pattern="[A-Za-z0-9._:\-]+" placeholder="Leave empty for the platform's default" hint="The provider's exact model id." />
              <Input label="API key" name="ai_key" type="password" autoComplete="off" placeholder={keys.ai_key_set ? `Saved ${keys.ai_key_hint}. Leave empty to keep it.` : "Paste the key"} hint="Stored encrypted. It is never shown again." className="sm:col-span-2" />
              <div className="flex flex-wrap gap-3 sm:col-span-2">
                <Button type="submit" disabled={busy !== null}>
                  {busy === "ai" ? "Saving…" : "Save"}
                </Button>
                <Button variant="outline" disabled={busy !== null || !keys.ai_active} onClick={() => test("ai")}>
                  {busy === "test-ai" ? "Testing…" : "Test connection"}
                </Button>
                {keys.ai_key_set ? (
                  <Button variant="ghost" disabled={busy !== null} onClick={() => save("ai", { ai_key: "" }, "Key removed. Back on the platform's provider.")}>
                    Remove key
                  </Button>
                ) : null}
              </div>
            </form>
            {messages.ai ? <div className="mt-4"><Notice tone={messages.ai.tone}>{messages.ai.text}</Notice></div> : null}
          </>
        )}
      </Panel>

      <Panel
        title="Email (Resend)"
        description="Confirmation emails, password resets and invitations for your community."
        action={keys.mail_active ? <Pill tone="good">Your account is in use</Pill> : <Pill>Using the platform&rsquo;s account</Pill>}
      >
        {!keys.allow_own_email_keys ? (
          <Notice>Email for your community is sent by the platform, under your community&rsquo;s name. To send from your own Resend account and address, ask the platform owner to allow it.</Notice>
        ) : (
          <>
            <form
              key={JSON.stringify(keys)}
              className="grid gap-4 sm:grid-cols-2"
              onSubmit={(event) => {
                event.preventDefault();
                const form = new FormData(event.currentTarget);
                const key = String(form.get("mail_key") ?? "");
                save("mail", { mail_from_address: form.get("mail_from_address") || null, mail_from_name: form.get("mail_from_name") || null, ...(key ? { mail_key: key } : {}) }, "Saved");
              }}
            >
              <Input label="Resend API key" name="mail_key" type="password" autoComplete="off" placeholder={keys.mail_key_set ? `Saved ${keys.mail_key_hint}. Leave empty to keep it.` : "re_…"} className="sm:col-span-2" />
              <Input label="Sender address" name="mail_from_address" type="email" defaultValue={keys.mail_from_address ?? ""} required hint="On a domain you have verified in Resend." />
              <Input label="Sender name" name="mail_from_name" defaultValue={keys.mail_from_name ?? ""} maxLength={80} placeholder="Your community's name" />
              <div className="flex flex-wrap gap-3 sm:col-span-2">
                <Button type="submit" disabled={busy !== null}>
                  {busy === "mail" ? "Saving…" : "Save"}
                </Button>
                <Button variant="outline" disabled={busy !== null || !keys.mail_active} onClick={() => test("mail")}>
                  {busy === "test-mail" ? "Sending…" : "Send me a test email"}
                </Button>
                {keys.mail_key_set ? (
                  <Button variant="ghost" disabled={busy !== null} onClick={() => save("mail", { mail_key: "" }, "Key removed. Back on the platform's account.")}>
                    Remove key
                  </Button>
                ) : null}
              </div>
            </form>
            {messages.mail ? <div className="mt-4"><Notice tone={messages.mail.tone}>{messages.mail.text}</Notice></div> : null}
          </>
        )}
      </Panel>
    </div>
  );
}
