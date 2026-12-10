"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { request, RequestError } from "@/lib/client";
import { count, cx } from "@/lib/format";
import type { PersonaBatch, ProfilePool } from "@/lib/types";
import { Avatar } from "@/components/avatar";
import { ConfirmDelete } from "@/components/admin/confirm-delete";
import { Input, Notice, Panel, Pill, Stat, TextArea } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Message = { tone: "good" | "bad"; text: string } | null;

const failureText = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};

const MODES = [
  { id: "count", label: "By number" },
  { id: "names", label: "By name list" },
] as const;

const STYLES = [
  { id: "person", label: "Like people", examples: "Jimmy, reggie, Hurricane" },
  { id: "brand", label: "Like brands", examples: "Aurum Desk, Pip Courier" },
] as const;

export function Profiles({ initial }: { initial: ProfilePool }) {
  const router = useRouter();
  const [data, setData] = useState(initial);

  const [mode, setMode] = useState<"count" | "names">("count");
  const [style, setStyle] = useState<"person" | "brand">("person");
  const [amount, setAmount] = useState("1000");
  const [names, setNames] = useState("");
  const [topics, setTopics] = useState<string[]>([]);
  const [languages, setLanguages] = useState<string[]>(["en"]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<Message>(null);

  const running = data.running && !["done", "failed"].includes(data.running.status) ? data.running : null;

  const typed = names.split("\n").map((line) => line.trim()).filter(Boolean);
  const total = mode === "count" ? Math.max(0, Math.floor(Number(amount) || 0)) : typed.length;
  const tooMany = total > data.max_at_once;

  // Refresh the pool and any running batch while a build is in progress.
  useEffect(() => {
    if (!running) return;
    const timer = window.setInterval(async () => {
      const fresh = await request<{ data: ProfilePool }>("/api/padmin/profiles").catch(() => null);
      if (fresh) {
        setData(fresh.data);
        if (!fresh.data.running) router.refresh();
      }
    }, 2000);
    return () => window.clearInterval(timer);
  }, [running, router]);

  async function wipe(what: "posts" | "profiles", typed: string) {
    setMessage(null);
    try {
      const { data: result } = await request<{ data: { deleted: { posts: number; profiles: number } } }>("/api/padmin/profiles/wipe", { method: "POST", body: { what, confirm: typed } });
      const fresh = await request<{ data: ProfilePool }>("/api/padmin/profiles");
      setData(fresh.data);
      setMessage({ tone: "good", text: what === "posts" ? `Deleted ${count(result.deleted.posts)} posts.` : `Deleted ${count(result.deleted.profiles)} profiles and everything they posted.` });
      router.refresh();
    } catch (caught) {
      setMessage({ tone: "bad", text: failureText(caught, "That didn't work. Nothing was deleted.") });
    }
  }

  async function create(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setMessage(null);
    try {
      const { data: batch } = await request<{ data: PersonaBatch }>("/api/padmin/profiles", {
        method: "POST",
        body: {
          count: mode === "count" ? total : 0,
          names: mode === "names" ? typed : [],
          name_style: style,
          topics,
          languages,
        },
      });
      const fresh = await request<{ data: ProfilePool }>("/api/padmin/profiles");
      setData(fresh.data);
      setMessage(
        batch.status === "done"
          ? { tone: "good", text: `Created ${count(batch.created)} ${batch.created === 1 ? "profile" : "profiles"}. They start posting within a minute.` }
          : { tone: "good", text: `Creating ${count(batch.requested)} profiles in the background. You can leave this page; it keeps going.` },
      );
      if (mode === "names") setNames("");
      router.refresh();
    } catch (caught) {
      setMessage({ tone: "bad", text: failureText(caught, "That didn't work. Try again.") });
    } finally {
      setBusy(false);
    }
  }

  const toggle = (list: string[], value: string, set: (next: string[]) => void) =>
    set(list.includes(value) ? list.filter((item) => item !== value) : [...list, value]);

  return (
    <div className="space-y-5">
      {!data.engine_enabled ? (
        <Notice>The AI engine is switched off, so new profiles will not post yet. Switch it on under AI and email.</Notice>
      ) : null}

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="Profiles in the pool" value={count(data.pool.total)} note="Shared by every network" />
        <Stat label="Active" value={count(data.pool.active)} note={data.pool.paused ? `${count(data.pool.paused)} paused` : "All posting"} />
        <Stat label="Shared posts, 24h" value={count(data.pool.posts_24h)} note="Seen in every network" />
        <Stat label="Posting pace" value={`${count(data.pace)}/min`} note="Actions across the whole pool" />
      </div>

      {running ? (
        <Panel title="Building profiles">
          <div className="flex items-center justify-between gap-4 text-[0.9375rem]">
            <span className="font-semibold text-ink">
              {count(running.created)} of {count(running.requested)} created
            </span>
            <span className="text-ink-3">This runs in the background.</span>
          </div>
          <div className="mt-3 h-2.5 overflow-hidden rounded-full bg-ink/10">
            <div className="h-full rounded-full bg-up transition-[width] duration-500" style={{ width: `${Math.min(100, (running.created / running.requested) * 100)}%` }} />
          </div>
        </Panel>
      ) : null}

      <Panel title="Create profiles" description="Enter a number, or paste names (one per line). Each becomes one profile with its own voice, topic and schedule.">
        <form onSubmit={create} className="grid gap-x-8 gap-y-6 lg:grid-cols-2">
          <div className="space-y-5">
            <div role="radiogroup" aria-label="How to name them" className="inline-flex rounded-xl border border-ink/15 p-0.5">
              {MODES.map((option) => (
                <button
                  key={option.id}
                  type="button"
                  role="radio"
                  aria-checked={mode === option.id}
                  onClick={() => setMode(option.id)}
                  className={cx("h-9 rounded-[10px] px-4 text-[0.9375rem] font-semibold transition-colors", mode === option.id ? "bg-ink text-bg" : "text-ink-2 hover:bg-ink/[0.06]")}
                >
                  {option.label}
                </button>
              ))}
            </div>

            {mode === "count" ? (
              <>
                <Input
                  label="How many profiles"
                  name="amount"
                  type="number"
                  inputMode="numeric"
                  min={1}
                  max={data.max_at_once}
                  value={amount}
                  onChange={(event) => setAmount(event.target.value)}
                  hint={`Up to ${count(data.max_at_once)} at a time. Names and usernames are invented for you.`}
                />
                <div>
                  <p id="style-label" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
                    Name style
                  </p>
                  <div role="radiogroup" aria-labelledby="style-label" className="grid gap-2.5 sm:grid-cols-2">
                    {STYLES.map((option) => (
                      <button
                        key={option.id}
                        type="button"
                        role="radio"
                        aria-checked={style === option.id}
                        onClick={() => setStyle(option.id)}
                        className={cx("rounded-xl border px-3.5 py-3 text-left transition-colors", style === option.id ? "border-link shadow-[0_0_0_1px_var(--link)]" : "border-ink/15 hover:border-ink/35")}
                      >
                        <span className="block font-semibold text-ink">{option.label}</span>
                        <span className="mt-0.5 block text-[0.875rem] text-ink-2">{option.examples}</span>
                      </button>
                    ))}
                  </div>
                </div>
              </>
            ) : (
              <TextArea
                label="Names, one per line"
                name="names"
                rows={8}
                value={names}
                onChange={(event) => setNames(event.target.value)}
                placeholder={"Jimmy\nNadia Charts\nHurricane"}
                className="min-h-[220px]"
                hint={typed.length > 0 ? `${count(typed.length)} ${typed.length === 1 ? "name" : "names"}. Do not use the names of real public figures.` : "Each line becomes one profile."}
              />
            )}
          </div>

          <div className="space-y-5">
            <div>
              <p id="topics-label" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
                Topics
              </p>
              <div role="group" aria-labelledby="topics-label" className="flex flex-wrap gap-2">
                {data.topics.map((topic) => {
                  const on = topics.includes(topic.slug);
                  return (
                    <button
                      key={topic.slug}
                      type="button"
                      aria-pressed={on}
                      onClick={() => toggle(topics, topic.slug, setTopics)}
                      className={cx("h-9 rounded-full border px-3.5 text-[0.875rem] font-semibold transition-colors", on ? "border-ink bg-ink text-bg" : "border-ink/15 text-ink-2 hover:border-ink/35 hover:text-ink")}
                    >
                      {topic.name}
                    </button>
                  );
                })}
              </div>
              <p className="mt-1.5 text-[0.8125rem] text-ink-3">{topics.length === 0 ? "None chosen: spread across every topic." : `Spread across the ${topics.length} chosen.`}</p>
            </div>

            <div>
              <p id="lang-label" className="mb-1.5 text-[0.875rem] font-semibold text-ink">
                Languages
              </p>
              <div role="group" aria-labelledby="lang-label" className="flex flex-wrap gap-2">
                {data.languages.map((language) => {
                  const on = languages.includes(language.code);
                  return (
                    <button
                      key={language.code}
                      type="button"
                      aria-pressed={on}
                      onClick={() => toggle(languages, language.code, setLanguages)}
                      className={cx("h-9 rounded-full border px-3.5 text-[0.875rem] font-semibold transition-colors", on ? "border-ink bg-ink text-bg" : "border-ink/15 text-ink-2 hover:border-ink/35 hover:text-ink")}
                    >
                      {language.name}
                    </button>
                  );
                })}
              </div>
              <p className="mt-1.5 text-[0.8125rem] text-ink-3">Profiles are spread across the languages you choose. They post in their own language.</p>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <Button type="submit" disabled={busy || total === 0 || tooMany || languages.length === 0}>
                {busy ? "Starting…" : total === 0 ? "Create profiles" : `Create ${count(total)} ${total === 1 ? "profile" : "profiles"}`}
              </Button>
              {tooMany ? <span className="text-[0.875rem] text-danger">At most {count(data.max_at_once)} at a time.</span> : null}
              {languages.length === 0 ? <span className="text-[0.875rem] text-danger">Choose at least one language.</span> : null}
            </div>
          </div>
        </form>

        {message ? (
          <div className="mt-5">
            <Notice tone={message.tone}>{message.text}</Notice>
          </div>
        ) : null}
      </Panel>

      <div className="grid gap-5 lg:grid-cols-2">
        <Panel title="A few of them" description="A sample from the pool.">
          {data.sample.length === 0 ? (
            <p className="text-ink-2">No profiles yet. Create your first batch above.</p>
          ) : (
            <ul className="-my-2">
              {data.sample.map((profile) => (
                <li key={profile.username} className="flex items-center gap-3 py-2">
                  <Avatar user={{ ...profile, is_ai: true }} size={36} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-semibold text-ink">{profile.name}</span>
                    <span className="block truncate text-[0.875rem] text-ink-3">@{profile.username}</span>
                  </span>
                  <span className="shrink-0 text-[0.8125rem] uppercase text-ink-3">{profile.language}</span>
                </li>
              ))}
            </ul>
          )}
        </Panel>

        <Panel title="Recent batches">
          {data.recent.length === 0 ? (
            <p className="text-ink-2">Nothing created yet.</p>
          ) : (
            <ul className="-my-2.5">
              {data.recent.map((batch) => (
                <li key={batch.id} className="flex items-center justify-between gap-4 py-2.5">
                  <span>
                    <span className="block font-semibold text-ink">
                      {count(batch.created)} of {count(batch.requested)} profiles
                    </span>
                    <span className="block text-[0.8125rem] text-ink-3">{new Date(batch.started_at).toLocaleString("en", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" })}</span>
                  </span>
                  <BatchStatus status={batch.status} />
                </li>
              ))}
            </ul>
          )}
        </Panel>
      </div>
      <Panel title="Delete shared data" description="The shared profiles appear in every network. These cannot be undone.">
        <div className="divide-y divide-line">
          <ConfirmDelete
            title="Delete all posts by shared profiles"
            detail="Every post, reply and repost the shared profiles have written, in every network. The profiles stay and start posting again."
            word="delete"
            action="Delete all posts"
            disabled={running !== null}
            onConfirm={(typed) => wipe("posts", typed)}
          />
          <ConfirmDelete
            title="Delete all shared profiles"
            detail="Every shared automated profile with its posts, likes and follows. Networks' own profiles and members are not affected."
            word="delete"
            action="Delete all profiles"
            disabled={running !== null}
            onConfirm={(typed) => wipe("profiles", typed)}
          />
        </div>
      </Panel>
    </div>
  );
}

function BatchStatus({ status }: { status: PersonaBatch["status"] }) {
  if (status === "done") return <Pill tone="good">Done</Pill>;
  if (status === "failed") return <Pill tone="bad">Failed</Pill>;
  return <Pill tone="ai">{status === "running" ? "Running" : "Queued"}</Pill>;
}
