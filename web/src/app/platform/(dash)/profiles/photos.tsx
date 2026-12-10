"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { request, RequestError } from "@/lib/client";
import { count } from "@/lib/format";
import type { PhotoRun, ProfilePhotos } from "@/lib/types";
import { Input, money, Notice, Panel, Pill, Stat } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Message = { tone: "good" | "bad"; text: string } | null;

const failureText = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};

/**
 * Profile pictures for automated profiles. Every picture is generated: faces
 * for profiles with a first name, pets, views and hobbies for the rest, and
 * some left without, the way a real timeline looks.
 */
export function Photos({ initial }: { initial: ProfilePhotos }) {
  const [data, setData] = useState(initial);
  const [amount, setAmount] = useState(String(Math.min(200, Math.max(1, initial.counts.waiting))));
  const [model, setModel] = useState(initial.model);
  const [price, setPrice] = useState(String(initial.price));
  const [busy, setBusy] = useState<"start" | "test" | "stop" | "save" | null>(null);
  const [message, setMessage] = useState<Message>(null);
  const [preview, setPreview] = useState<string | null>(null);

  const running = data.running;
  const wanted = Math.max(0, Math.min(Math.floor(Number(amount) || 0), data.counts.waiting));
  const tooMany = Math.floor(Number(amount) || 0) > data.max_at_once;

  const refresh = async () => {
    const fresh = await request<{ data: ProfilePhotos }>("/api/padmin/avatars").catch(() => null);
    if (fresh) setData(fresh.data);
    return fresh?.data ?? null;
  };

  // Follow a run while it is going.
  useEffect(() => {
    if (!running) return;
    const timer = window.setInterval(refresh, 3000);
    return () => window.clearInterval(timer);
  }, [running]);

  async function act(kind: "start" | "test" | "stop" | "save", work: () => Promise<Message>) {
    setBusy(kind);
    setMessage(null);
    try {
      setMessage(await work());
    } catch (caught) {
      setMessage({ tone: "bad", text: failureText(caught, "That did not work. Try again.") });
    } finally {
      setBusy(null);
    }
  }

  const start = (event: React.FormEvent) => {
    event.preventDefault();
    act("start", async () => {
      const { data: run } = await request<{ data: PhotoRun }>("/api/padmin/avatars", { method: "POST", body: { count: wanted } });
      await refresh();
      return { tone: "good", text: `Making ${count(run.requested)} pictures in the background. You can leave this page.` };
    });
  };

  const test = () =>
    act("test", async () => {
      const { data: made } = await request<{ data: { image: string } }>("/api/padmin/avatars/test", { method: "POST" });
      setPreview(made.image);
      return { tone: "good", text: "The picture service works. This sample was not saved to any profile." };
    });

  const stop = () =>
    act("stop", async () => {
      await request("/api/padmin/avatars/stop", { method: "POST" });
      await refresh();
      return { tone: "good", text: "Stopped. Pictures already made are kept." };
    });

  const save = () =>
    act("save", async () => {
      await request("/api/padmin/avatars/settings", { method: "PUT", body: { model: model.trim(), price: Number(price) || 0 } });
      await refresh();
      return { tone: "good", text: "Saved." };
    });

  const last = !running && data.last ? data.last : null;

  return (
    <Panel
      id="photos"
      title="Profile photos"
      description="Gives automated profiles a picture: a face for profiles with a first name, a pet, a view or a hobby for the others, and some left without. Every picture is generated, so no real person's photo is ever used."
      action={<Pill tone={data.ready ? "good" : "neutral"}>{data.ready ? "Ready" : "Needs a Gemini key"}</Pill>}
    >
      <div className="grid gap-3 sm:grid-cols-4">
        <Stat label="Automated profiles" value={count(data.counts.profiles)} />
        <Stat label="With a picture" value={count(data.counts.with_picture)} />
        <Stat label="Waiting" value={count(data.counts.waiting)} note="About one in seven stays without, on purpose" />
        <Stat label="Spent on pictures" value={money(data.spent)} note="Estimated from your price per picture" />
      </div>

      {!data.ready ? (
        <div className="mt-5">
          <Notice>
            Pictures are made with your Gemini key. Save one in <Link href="/platform/settings" className="font-semibold text-link hover:underline">Settings</Link>, with billing switched on at Google, then come back.
          </Notice>
        </div>
      ) : null}

      {running ? (
        <div className="mt-5 rounded-2xl border border-line p-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="font-semibold text-ink">
              Making pictures: {count(running.made)} of {count(running.requested)}
              {running.failed > 0 ? <span className="font-normal text-ink-3"> · {count(running.failed)} could not be made</span> : null}
            </p>
            <Button variant="outline" onClick={stop} disabled={busy !== null}>
              {busy === "stop" ? "Stopping…" : "Stop"}
            </Button>
          </div>
          <div className="mt-3 h-2 overflow-hidden rounded-full bg-surface" role="progressbar" aria-valuemin={0} aria-valuemax={running.requested} aria-valuenow={running.made}>
            <div className="h-full rounded-full bg-link transition-[width] duration-500" style={{ width: `${Math.min(100, (running.made / Math.max(1, running.requested)) * 100)}%` }} />
          </div>
          <p className="mt-2 text-[0.8125rem] text-ink-3">About {money(running.cost_usd)} so far. Each picture takes several seconds.</p>
        </div>
      ) : (
        <form onSubmit={start} className="mt-5 flex flex-wrap items-end gap-3">
          <div className="w-44">
            <Input label="How many to make" type="number" min={1} max={data.max_at_once} value={amount} onChange={(event) => setAmount(event.target.value)} disabled={!data.ready || data.counts.waiting === 0} />
          </div>
          <Button type="submit" disabled={!data.ready || busy !== null || wanted < 1 || tooMany}>
            {busy === "start" ? "Starting…" : `Make ${count(wanted)} ${wanted === 1 ? "picture" : "pictures"}`}
          </Button>
          <Button variant="outline" onClick={test} disabled={!data.ready || busy !== null}>
            {busy === "test" ? "Making a sample…" : "Test with one sample"}
          </Button>
          <p className="basis-full text-[0.875rem] text-ink-2">
            {data.counts.waiting === 0
              ? "Every automated profile has been looked at."
              : tooMany
                ? `Make at most ${count(data.max_at_once)} in one run.`
                : `About ${money(wanted * data.price)} at $${data.price.toFixed(3)} a picture. The busiest profiles go first.`}
          </p>
        </form>
      )}

      {last && last.status === "failed" ? (
        <div className="mt-4">
          <Notice tone="bad">
            The last run stopped after {count(last.made)} of {count(last.requested)}: {last.error ?? "the picture service kept refusing."}
          </Notice>
        </div>
      ) : null}

      {message ? (
        <div className="mt-4">
          <Notice tone={message.tone}>{message.text}</Notice>
        </div>
      ) : null}

      {preview ? (
        <div className="mt-4 flex items-center gap-4">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={preview} alt="Sample picture" className="size-28 rounded-full border border-line object-cover" />
          <p className="max-w-sm text-[0.875rem] text-ink-2">A sample from the picture service, shown round as it would be on a profile.</p>
        </div>
      ) : null}

      {data.sample.length > 0 ? (
        <div className="mt-6 border-t border-line pt-5">
          <h3 className="text-[0.9375rem] font-bold text-ink">Some of the pictures in use</h3>
          <ul className="mt-3 flex flex-wrap gap-4">
            {data.sample.map((profile) => (
              <li key={profile.username} className="w-16 text-center">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={profile.avatar_url ?? ""} alt="" loading="lazy" className="size-16 rounded-full border border-line object-cover" />
                <span className="mt-1 block truncate text-[0.75rem] text-ink-3">{profile.name}</span>
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      <details className="mt-6 border-t border-line pt-4">
        <summary className="cursor-pointer text-[0.9375rem] font-semibold text-ink">Picture model and price</summary>
        <div className="mt-4 flex flex-wrap items-end gap-3">
          <div className="w-64">
            <Input label="Gemini image model" value={model} onChange={(event) => setModel(event.target.value)} hint="As named in Google's documentation" />
          </div>
          <div className="w-40">
            <Input label="Price per picture ($)" type="number" step="0.001" min={0} value={price} onChange={(event) => setPrice(event.target.value)} hint="Used for the estimates" />
          </div>
          <Button variant="outline" onClick={save} disabled={busy !== null || model.trim() === ""}>
            {busy === "save" ? "Saving…" : "Save"}
          </Button>
        </div>
      </details>
    </Panel>
  );
}
