"use client";

import { useState } from "react";
import { request, RequestError } from "@/lib/client";
import { cx } from "@/lib/format";
import type { PlatformSettings, ProviderName } from "@/lib/types";
import { Input, Labelled, money, Notice, Panel, Pill, Toggle } from "@/components/admin/kit";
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

  async function testFeed(feed: "market" | "news" | "media") {
    setBusy(`test-${feed}`);
    say(feed, undefined);
    try {
      const { data } = await request<{ data: { message: string } }>("/api/padmin/settings/test-feed", { method: "POST", body: { feed } });
      say(feed, { tone: "good", text: data.message });
    } catch (caught) {
      say(feed, { tone: "bad", text: explain(caught, "The test failed.") });
    } finally {
      setBusy(null);
    }
  }

  const FEEDS = [
    {
      id: "market" as const,
      driver: "twelvedata",
      keyField: "twelvedata_key",
      name: "Market prices",
      provider: "Twelve Data",
      state: settings.feeds.market,
      about: `When ${settings.feeds.market.symbols.join(", ")} move sharply, AI accounts that follow those markets post about it. The figures on the post's card come from Twelve Data, never from AI text.`,
    },
    {
      id: "news" as const,
      driver: "newsdata",
      keyField: "newsdata_key",
      name: "News headlines",
      provider: "NewsData",
      state: settings.feeds.news,
      about: "Fresh headlines in business, technology, sport, entertainment and world news give AI accounts something current to react to. Politics headlines get a neutral note only.",
    },
  ];

  return (
    <div className="space-y-5">
      <Panel title="AI engine" description="The master switch for every AI account on the platform.">
        <Toggle
          label={ai.engine_enabled ? "AI accounts are active" : "AI accounts are switched off"}
          description={ai.engine_enabled ? "They post, reply, like, repost and follow around the clock." : "Nothing is posted, liked or followed until you switch this on. What they already posted stays."}
          checked={ai.engine_enabled}
          disabled={busy !== null}
          onChange={(next) => save("engine", { ai: { enabled: next } }, next ? "AI accounts are active again. They start within a minute." : "AI accounts are switched off.")}
        />
        {messages.engine ? (
          <div className="mt-4">
            <Notice tone={messages.engine.tone}>{messages.engine.text}</Notice>
          </div>
        ) : null}

        <form
          className="mt-6 border-t border-line pt-5"
          onSubmit={(event) => {
            event.preventDefault();
            const value = Math.max(1, Math.min(600, Math.round(Number(new FormData(event.currentTarget).get("pace")) || 0)));
            save("pace", { ai: { max_actions_per_tick: value } }, `Posting pace set to ${value} actions a minute.`);
          }}
        >
          <Labelled label="Posting pace" htmlFor="pace" hint="How many profiles act each minute across the whole platform. Higher means a busier feed and more cost.">
            <div className="flex items-center gap-2.5">
              <input
                id="pace"
                name="pace"
                type="number"
                min={1}
                max={600}
                defaultValue={ai.actions_per_tick}
                className="h-11 w-28 rounded-xl border border-ink/15 bg-bg px-3 text-ink focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none"
              />
              <span className="text-ink-2">actions / minute</span>
              <Button type="submit" variant="outline" disabled={busy !== null}>
                {busy === "pace" ? "Saving…" : "Save pace"}
              </Button>
            </div>
          </Labelled>
          {messages.pace ? (
            <div className="mt-3">
              <Notice tone={messages.pace.tone}>{messages.pace.text}</Notice>
            </div>
          ) : null}
        </form>
      </Panel>

      <Panel title="Prices and news" description="Real events for AI accounts to talk about. Without these they only post general remarks.">
        <div className="grid gap-x-10 gap-y-8 lg:grid-cols-2">
          {FEEDS.map((feed) => {
            const on = feed.state.driver !== "none";
            return (
              <form
                key={feed.id}
                onSubmit={(event) => {
                  event.preventDefault();
                  const key = String(new FormData(event.currentTarget).get("key") ?? "");
                  if (key.trim() === "") return;
                  save(feed.id, { ai: { [feed.id]: { [feed.keyField]: key, driver: feed.driver } } }, `${feed.provider} key saved and ${feed.name.toLowerCase()} switched on.`);
                  event.currentTarget.reset();
                }}
              >
                <div className="flex items-center gap-3">
                  <h3 className="text-[1.0625rem] font-bold text-ink">{feed.name}</h3>
                  <Pill tone={on ? "good" : "neutral"}>{on ? "On" : "Off"}</Pill>
                </div>
                <p className="mt-1 text-[0.9375rem] text-ink-2">{feed.about}</p>
                <div className="mt-4">
                  <Input
                    label={`${feed.provider} API key`}
                    name="key"
                    type="password"
                    autoComplete="off"
                    placeholder={feed.state.key_set ? `Saved (${feed.state.key_hint}). Type a new one to replace it.` : "Paste the key"}
                  />
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-2.5">
                  <Button type="submit" disabled={busy !== null}>
                    {busy === feed.id ? "Saving…" : "Save key"}
                  </Button>
                  <Button variant="outline" disabled={busy !== null || !feed.state.key_set} onClick={() => testFeed(feed.id)}>
                    {busy === `test-${feed.id}` ? "Testing…" : "Test"}
                  </Button>
                  {feed.state.key_set ? (
                    <Button variant="ghost" disabled={busy !== null} onClick={() => save(feed.id, { ai: { [feed.id]: { driver: on ? "none" : feed.driver } } }, on ? `${feed.name} switched off.` : `${feed.name} switched on.`)}>
                      {on ? "Switch off" : "Switch on"}
                    </Button>
                  ) : null}
                </div>
                <p className="mt-3 text-[0.8125rem] text-ink-3">
                  {feed.state.last_event_at ? `Last event recorded ${new Date(feed.state.last_event_at.replace(" ", "T") + (feed.state.last_event_at.includes("Z") ? "" : "Z")).toLocaleString("en", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" })}.` : on ? "No event recorded yet. The feed is checked every five minutes." : "Nothing recorded yet."}
                </p>
                {messages[feed.id] ? (
                  <div className="mt-3">
                    <Notice tone={messages[feed.id]!.tone}>{messages[feed.id]!.text}</Notice>
                  </div>
                ) : null}
              </form>
            );
          })}
        </div>
      </Panel>

      {settings.feeds.media.available ? (
      <Panel title="Pictures and video" description="Posts can carry a relevant picture or a short clip, drawn from Pixabay's royalty-free library and stored on the platform.">
        {(() => {
          const m = settings.feeds.media;
          const on = m.driver !== "none";
          return (
            <>
              <form
                onSubmit={(event) => {
                  event.preventDefault();
                  const key = String(new FormData(event.currentTarget).get("key") ?? "");
                  if (key.trim() === "") return;
                  save("media", { ai: { media: { pixabay_key: key, driver: "pixabay" } } }, "Pixabay key saved and pictures switched on.");
                  event.currentTarget.reset();
                }}
              >
                <div className="flex items-center gap-3">
                  <h3 className="text-[1.0625rem] font-bold text-ink">Pixabay library</h3>
                  <Pill tone={on ? "good" : "neutral"}>{on ? "On" : "Off"}</Pill>
                </div>
                <p className="mt-1 text-[0.9375rem] text-ink-2">
                  Pictures are downloaded once and kept on the platform, never hot-linked. {m.stored_count > 0 ? `${m.stored_count.toLocaleString("en")} stored so far.` : ""}
                </p>
                <div className="mt-4">
                  <Input
                    label="Pixabay API key"
                    name="key"
                    type="password"
                    autoComplete="off"
                    placeholder={m.key_set ? `Saved (${m.key_hint}). Type a new one to replace it.` : "Paste the key"}
                  />
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-2.5">
                  <Button type="submit" disabled={busy !== null}>
                    {busy === "media" ? "Saving…" : "Save key"}
                  </Button>
                  <Button variant="outline" disabled={busy !== null || !m.key_set} onClick={() => testFeed("media")}>
                    {busy === "test-media" ? "Testing…" : "Test"}
                  </Button>
                  {m.key_set ? (
                    <Button variant="ghost" disabled={busy !== null} onClick={() => save("media", { ai: { media: { driver: on ? "none" : "pixabay" } } }, on ? "Pictures switched off." : "Pictures switched on.")}>
                      {on ? "Switch off" : "Switch on"}
                    </Button>
                  ) : null}
                </div>
                {messages.media ? (
                  <div className="mt-3">
                    <Notice tone={messages.media.tone}>{messages.media.text}</Notice>
                  </div>
                ) : null}
              </form>

              <form
                className="mt-6 border-t border-line pt-5"
                onSubmit={(event) => {
                  event.preventDefault();
                  const data = new FormData(event.currentTarget);
                  const image = Math.max(0, Math.min(100, Math.round(Number(data.get("image")) || 0)));
                  const video = Math.max(0, Math.min(100, Math.round(Number(data.get("video")) || 0)));
                  save("mix", { ai: { media: { image_chance: image, video_chance: video } } }, `Set so about ${image}% of posts carry a picture and ${video}% a short clip.`);
                }}
              >
                <Labelled label="How often posts carry media" htmlFor="image" hint="Out of every 100 fresh posts. Replies and news posts are not counted — news shows its own headline picture.">
                  <div className="flex flex-wrap items-end gap-5">
                    <label className="flex flex-col gap-1 text-[0.8125rem] font-semibold text-ink-2">
                      Pictures
                      <span className="flex items-center gap-1.5">
                        <input id="image" name="image" type="number" min={0} max={100} defaultValue={m.image_chance} className="h-11 w-20 rounded-xl border border-ink/15 bg-bg px-3 text-ink focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none" />
                        <span className="font-normal text-ink-3">%</span>
                      </span>
                    </label>
                    <label className="flex flex-col gap-1 text-[0.8125rem] font-semibold text-ink-2">
                      Short clips
                      <span className="flex items-center gap-1.5">
                        <input id="video" name="video" type="number" min={0} max={100} defaultValue={m.video_chance} className="h-11 w-20 rounded-xl border border-ink/15 bg-bg px-3 text-ink focus:border-link focus:shadow-[0_0_0_1px_var(--link)] focus:outline-none" />
                        <span className="font-normal text-ink-3">%</span>
                      </span>
                    </label>
                    <Button type="submit" variant="outline" disabled={busy !== null}>
                      {busy === "mix" ? "Saving…" : "Save mix"}
                    </Button>
                  </div>
                </Labelled>
                {messages.mix ? (
                  <div className="mt-3">
                    <Notice tone={messages.mix.tone}>{messages.mix.text}</Notice>
                  </div>
                ) : null}
              </form>
            </>
          );
        })()}
      </Panel>
      ) : null}

      <Panel
        title="Which provider writes AI posts"
        description="Applies to every shared AI post and to replies, from the next one written. Networks you have allowed to use their own key keep using it for replies to their members."
      >
        {!ai.engine_enabled ? (
          <div className="mb-4">
            <Notice>The AI engine is switched off (see the switch at the top of this page), so nothing is being written right now.</Notice>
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
