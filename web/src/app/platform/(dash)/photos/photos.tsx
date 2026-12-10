"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { request, RequestError } from "@/lib/client";
import { count, cx } from "@/lib/format";
import type { PhotoRun, PhotoSet, ProfilePhotos } from "@/lib/types";
import { ConfirmDelete } from "@/components/admin/confirm-delete";
import { Input, money, Notice, Panel, Pill, Stat } from "@/components/admin/kit";
import { Button } from "@/components/ui";

type Message = { tone: "good" | "bad"; text: string } | null;

const failureText = (caught: unknown, fallback: string) => {
  const failure = caught instanceof RequestError ? caught : null;
  return (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || fallback;
};

const SOURCES = [
  { id: "library", label: "My uploaded photos", detail: "Upload as many as you like. Each profile gets one at random, and no two profiles share one. Free." },
  { id: "generate", label: "Generated photos", detail: "Made one by one with your Gemini key to fit each profile. Paid per picture." },
] as const;

const SETS: { id: PhotoSet; label: string; detail: string }[] = [
  { id: "f", label: "Women", detail: "Faces, for profiles with a woman's name" },
  { id: "m", label: "Men", detail: "Faces, for profiles with a man's name" },
  { id: "other", label: "Other", detail: "Pets, views, objects, drawings, for nicknames" },
];

/** Shrinks a picture in the browser to a 400px square JPEG, so thousands upload quickly. */
async function shrink(file: File): Promise<Blob | null> {
  try {
    const bitmap = await createImageBitmap(file);
    const side = Math.min(bitmap.width, bitmap.height);
    const canvas = document.createElement("canvas");
    canvas.width = canvas.height = 400;
    canvas.getContext("2d")?.drawImage(bitmap, (bitmap.width - side) / 2, (bitmap.height - side) / 2, side, side, 0, 0, 400, 400);
    bitmap.close();
    return await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.86));
  } catch {
    return null;
  }
}

export function Photos({ initial }: { initial: ProfilePhotos }) {
  const [data, setData] = useState(initial);
  const [amount, setAmount] = useState(String(Math.min(200, Math.max(1, initial.counts.waiting))));
  const [model, setModel] = useState(initial.model);
  const [price, setPrice] = useState(String(initial.price));
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<Message>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [upload, setUpload] = useState<{ set: PhotoSet; done: number; total: number } | null>(null);
  const picker = useRef<HTMLInputElement>(null);
  const pickingFor = useRef<PhotoSet>("f");

  const running = data.running;
  const fromLibrary = data.source === "library";
  const wanted = Math.max(0, Math.min(Math.floor(Number(amount) || 0), data.counts.waiting));
  const tooMany = Math.floor(Number(amount) || 0) > data.max_at_once;
  const unused = data.library.f.unused + data.library.m.unused + data.library.other.unused;

  const refresh = async () => {
    const fresh = await request<{ data: ProfilePhotos }>("/api/padmin/avatars").catch(() => null);
    if (fresh) setData(fresh.data);
  };

  // Follow a run while it is going.
  useEffect(() => {
    if (!running) return;
    const timer = window.setInterval(refresh, 3000);
    return () => window.clearInterval(timer);
  }, [running]);

  async function act(kind: string, work: () => Promise<Message>) {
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

  const choose = (source: "generate" | "library") =>
    act("source", async () => {
      await request("/api/padmin/avatars/settings", { method: "PUT", body: { source } });
      await refresh();
      return { tone: "good", text: source === "library" ? "Using your uploaded photos. New profiles get one as they are created." : "Using generated photos." };
    });

  const start = (event?: React.FormEvent) => {
    event?.preventDefault();
    act("start", async () => {
      const { data: run } = await request<{ data: PhotoRun }>("/api/padmin/avatars", { method: "POST", body: fromLibrary ? {} : { count: wanted } });
      await refresh();
      return { tone: "good", text: fromLibrary ? "Handing out your photos now." : `Making ${count(run.requested)} pictures in the background. You can leave this page.` };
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
      return { tone: "good", text: "Stopped. Pictures already given are kept." };
    });

  const save = () =>
    act("save", async () => {
      await request("/api/padmin/avatars/settings", { method: "PUT", body: { model: model.trim(), price: Number(price) || 0 } });
      await refresh();
      return { tone: "good", text: "Saved." };
    });

  // Pictures are shrunk here and sent twenty at a time, so any number can be chosen.
  async function send(files: FileList | null) {
    const set = pickingFor.current;
    const chosen = Array.from(files ?? []).filter((file) => file.type.startsWith("image/"));
    if (picker.current) picker.current.value = "";
    if (chosen.length === 0) return;

    setMessage(null);
    setUpload({ set, done: 0, total: chosen.length });
    let added = 0;
    let skipped = 0;

    for (let i = 0; i < chosen.length; i += 20) {
      const form = new FormData();
      form.append("kind", set);
      let inBatch = 0;
      for (const file of chosen.slice(i, i + 20)) {
        const small = await shrink(file);
        if (small) {
          form.append("files[]", small, "photo.jpg");
          inBatch++;
        } else {
          skipped++;
        }
      }
      if (inBatch > 0) {
        try {
          await request("/api/padmin/avatars/library", { method: "POST", body: form });
          added += inBatch;
        } catch {
          skipped += inBatch;
        }
      }
      setUpload({ set, done: Math.min(chosen.length, i + 20), total: chosen.length });
    }

    setUpload(null);
    await refresh();
    setMessage({
      tone: added > 0 ? "good" : "bad",
      text: `Added ${count(added)} ${added === 1 ? "photo" : "photos"}.${skipped > 0 ? ` ${count(skipped)} could not be read and were skipped.` : ""}`,
    });
  }

  const removeUnused = (set: PhotoSet) =>
    act(`remove-${set}`, async () => {
      const { data: result } = await request<{ data: { removed: number } }>("/api/padmin/avatars/library", { method: "DELETE", body: { kind: set } });
      await refresh();
      return { tone: "good", text: `Removed ${count(result.removed)} unused ${result.removed === 1 ? "photo" : "photos"}.` };
    });

  const last = !running && data.last ? data.last : null;

  return (
    <div className="space-y-6">
      <Panel title="Where profile photos come from">
        <div role="radiogroup" aria-label="Where profile photos come from" className="grid gap-3 sm:grid-cols-2">
          {SOURCES.map((option) => {
            const on = data.source === option.id;
            return (
              <button
                key={option.id}
                type="button"
                role="radio"
                aria-checked={on}
                disabled={busy !== null || running !== null}
                onClick={() => (on ? undefined : choose(option.id))}
                className={cx(
                  "rounded-2xl border p-4 text-left transition-colors disabled:cursor-not-allowed",
                  on ? "border-link bg-link/[0.06] shadow-[inset_0_0_0_1px_var(--link)]" : "border-line hover:bg-surface",
                )}
              >
                <span className="flex items-center justify-between gap-3">
                  <span className="font-bold text-ink">{option.label}</span>
                  {on ? <Pill tone="good">In use</Pill> : null}
                </span>
                <span className="mt-1 block text-[0.875rem] text-ink-2">{option.detail}</span>
              </button>
            );
          })}
        </div>

        <div className="mt-5 grid gap-3 sm:grid-cols-3">
          <Stat label="Automated profiles" value={count(data.counts.profiles)} />
          <Stat label="With a picture" value={count(data.counts.with_picture)} />
          <Stat label="Waiting" value={count(data.counts.waiting)} note={fromLibrary && unused === 0 && data.counts.waiting > 0 ? "Upload more photos to cover them" : "About one in seven stays without, as on any real network"} />
        </div>

        {running ? (
          <div className="mt-5 rounded-2xl border border-line p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <p className="font-semibold text-ink">
                {fromLibrary ? "Handing out photos" : "Making pictures"}: {count(running.made)}
                {fromLibrary ? " given" : ` of ${count(running.requested)}`}
                {running.failed > 0 ? <span className="font-normal text-ink-3"> · {count(running.failed)} {fromLibrary ? "still waiting for a photo" : "could not be made"}</span> : null}
              </p>
              <Button variant="outline" onClick={stop} disabled={busy !== null}>
                {busy === "stop" ? "Stopping…" : "Stop"}
              </Button>
            </div>
            <div className="mt-3 h-2 overflow-hidden rounded-full bg-surface" role="progressbar" aria-valuemin={0} aria-valuemax={running.requested} aria-valuenow={running.made}>
              <div className="h-full rounded-full bg-link transition-[width] duration-500" style={{ width: `${Math.min(100, ((running.made + running.failed) / Math.max(1, running.requested)) * 100)}%` }} />
            </div>
            {!fromLibrary ? <p className="mt-2 text-[0.8125rem] text-ink-3">About {money(running.cost_usd)} so far. Each picture takes several seconds.</p> : null}
          </div>
        ) : null}

        {message ? (
          <div className="mt-4">
            <Notice tone={message.tone}>{message.text}</Notice>
          </div>
        ) : null}
      </Panel>

      {fromLibrary ? (
        <Panel
          title="Your photo library"
          description="Choose any number of files at once. They are shrunk to profile size before they are sent, so a few thousand take a minute or two."
        >
          <input ref={picker} type="file" accept="image/*" multiple hidden onChange={(event) => send(event.target.files)} />
          <div className="grid gap-3 sm:grid-cols-3">
            {SETS.map((set) => {
              const numbers = data.library[set.id];
              const uploading = upload?.set === set.id ? upload : null;
              return (
                <div key={set.id} className="flex flex-col rounded-2xl border border-line p-4">
                  <h3 className="font-bold text-ink">{set.label}</h3>
                  <p className="text-[0.8125rem] text-ink-3">{set.detail}</p>
                  <p className="mt-3 text-[1.5rem] font-extrabold leading-none text-ink">{count(numbers.total)}</p>
                  <p className="mt-1 text-[0.8125rem] text-ink-2">{count(numbers.unused)} not used yet</p>
                  <div className="mt-4 flex flex-wrap gap-2">
                    <Button
                      size="sm"
                      disabled={upload !== null || busy !== null}
                      onClick={() => {
                        pickingFor.current = set.id;
                        picker.current?.click();
                      }}
                    >
                      {uploading ? `Uploading ${count(uploading.done)} of ${count(uploading.total)}` : "Upload photos"}
                    </Button>
                    {numbers.unused > 0 ? (
                      <Button size="sm" variant="ghost" disabled={upload !== null || busy !== null} onClick={() => removeUnused(set.id)}>
                        Remove unused
                      </Button>
                    ) : null}
                  </div>
                </div>
              );
            })}
          </div>

          <div className="mt-5 flex flex-wrap items-center gap-3">
            <Button onClick={() => start()} disabled={busy !== null || running !== null || upload !== null || unused === 0 || data.counts.waiting === 0}>
              {busy === "start" ? "Starting…" : `Give photos to ${count(data.counts.waiting)} waiting ${data.counts.waiting === 1 ? "profile" : "profiles"}`}
            </Button>
            <p className="text-[0.875rem] text-ink-2">
              {data.counts.waiting === 0
                ? "Every profile has been looked at. Profiles you create from now on get a photo straight away."
                : unused === 0
                  ? "Upload photos first."
                  : "Profiles you create from now on get a photo straight away."}
            </p>
          </div>

          <div className="mt-5">
            <Notice>
              Upload only pictures you have the right to use, such as generated faces or licensed stock. Photos of real people copied from social networks or search results are not yours to put on another account, and can get a network reported and taken down.
            </Notice>
          </div>
        </Panel>
      ) : (
        <Panel
          title="Generated photos"
          description="A face for profiles with a first name, a pet, a view or a hobby for the others. Every picture is made new, so none is of a real person."
          action={<Pill tone={data.ready ? "good" : "neutral"}>{data.ready ? "Ready" : "Needs a Gemini key"}</Pill>}
        >
          {!data.ready ? (
            <Notice>
              Pictures are made with your Gemini key. Save one in <Link href="/settings" className="font-semibold text-link hover:underline">AI and email</Link>, with billing switched on at Google, then come back.
            </Notice>
          ) : null}

          {!running ? (
            <form onSubmit={start} className="mt-4 flex flex-wrap items-end gap-3">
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
                    : `About ${money(wanted * data.price)} at $${data.price.toFixed(3)} a picture. The busiest profiles go first. Spent so far: ${money(data.spent)}.`}
              </p>
            </form>
          ) : null}

          {last && last.status === "failed" ? (
            <div className="mt-4">
              <Notice tone="bad">
                The last run stopped after {count(last.made)} of {count(last.requested)}: {last.error ?? "the picture service kept refusing."}
              </Notice>
            </div>
          ) : null}

          {preview ? (
            <div className="mt-4 flex items-center gap-4">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={preview} alt="Sample picture" className="size-28 rounded-full border border-line object-cover" />
              <p className="max-w-sm text-[0.875rem] text-ink-2">A sample from the picture service, shown round as it would be on a profile.</p>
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
      )}

      {data.sample.length > 0 ? (
        <Panel title="Some of the pictures in use">
          <ul className="flex flex-wrap gap-4">
            {data.sample.map((profile) => (
              <li key={profile.username} className="w-16 text-center">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={profile.avatar_url ?? ""} alt="" loading="lazy" className="size-16 rounded-full border border-line object-cover" />
                <span className="mt-1 block truncate text-[0.75rem] text-ink-3">{profile.name}</span>
              </li>
            ))}
          </ul>
        </Panel>
      ) : null}

      {data.counts.with_picture > 0 ? (
        <Panel title="Start again">
          <ConfirmDelete
            title="Take the picture off every automated profile"
            detail="Use this to redo them from the other source. Your uploaded photos go back into the library; generated ones are deleted. Members' own pictures are not touched."
            word="remove"
            action="Remove all pictures"
            disabled={running !== null}
            onConfirm={async (typed) => {
              await act("clear", async () => {
                const { data: result } = await request<{ data: { cleared: number } }>("/api/padmin/avatars/clear", { method: "POST", body: { confirm: typed } });
                await refresh();
                return { tone: "good", text: `Pictures removed from ${count(result.cleared)} profiles.` };
              });
            }}
          />
        </Panel>
      ) : null}
    </div>
  );
}
