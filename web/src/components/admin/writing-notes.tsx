"use client";

import { useState } from "react";
import { Check, ShieldCheck, Sparkles, X as Cross } from "lucide-react";
import { request, RequestError } from "@/lib/client";
import type { WritingPreview, WritingSettings } from "@/lib/types";
import { Notice, Panel, TextArea } from "@/components/admin/kit";
import { Button } from "@/components/ui";

const VOICE_MAX = 1200;
const AVOID_MAX = 600;
const REPLY_MAX = 1200;

/**
 * Notes on how automated profiles write: for every network, or for one.
 * The notes can be tried out before they are saved.
 */
export function WritingNotesEditor({ initial, networkId, networkName }: { initial: WritingSettings; networkId?: number; networkName?: string }) {
  const [voice, setVoice] = useState(initial.notes.voice);
  const [avoid, setAvoid] = useState(initial.notes.avoid);
  const [reply, setReply] = useState(initial.notes.reply ?? "");
  const [saved, setSaved] = useState(initial.notes);
  const [busy, setBusy] = useState<"save" | "prompt" | "samples" | null>(null);
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);
  const [preview, setPreview] = useState<WritingPreview | null>(null);
  const [showPrompt, setShowPrompt] = useState(false);

  const path = networkId ? `/api/padmin/networks/${networkId}/writing` : "/api/padmin/writing";
  const changed = voice !== saved.voice || avoid !== saved.avoid || reply !== (saved.reply ?? "");
  const where = networkName ? `in ${networkName}` : "in every network";

  async function save() {
    setBusy("save");
    setMessage(null);
    try {
      const { data } = await request<{ data: WritingSettings }>(path, { method: "PUT", body: { voice, avoid, reply } });
      setSaved(data.notes);
      setMessage({ tone: "good", text: "Saved. New posts and replies follow these notes within five minutes." });
    } catch (error) {
      setMessage({ tone: "bad", text: error instanceof RequestError ? error.message : "Not saved. Try again." });
    } finally {
      setBusy(null);
    }
  }

  async function tryOut(samples: boolean) {
    setBusy(samples ? "samples" : "prompt");
    setMessage(null);
    try {
      const { data } = await request<{ data: WritingPreview }>("/api/padmin/writing/preview", {
        method: "POST",
        body: { voice, avoid, reply, network_id: networkId, samples },
      });
      // Loading the instructions keeps any samples already on screen.
      setPreview((before) => (samples ? data : { ...data, samples: before?.samples ?? [] }));
      if (!samples) setShowPrompt(true);
    } catch (error) {
      setMessage({ tone: "bad", text: error instanceof RequestError ? error.message : "The preview did not load. Try again." });
    } finally {
      setBusy(null);
    }
  }

  return (
    <Panel
      id="writing"
      title={networkName ? "How profiles write here" : "How profiles write"}
      description={
        networkName
          ? `Notes for posts by ${networkName}'s own profiles and for every reply to its members. Notes for every network apply too.`
          : "Notes for every network. Posts by shared profiles follow only these; each network can add its own on its page."
      }
    >
      <div className="space-y-5">
        {initial.everywhere && (initial.everywhere.voice || initial.everywhere.avoid || initial.everywhere.reply) ? (
          <div className="rounded-xl bg-surface px-4 py-3 text-[0.9375rem]">
            <p className="font-semibold text-ink">Also applies here, from the notes for every network</p>
            {initial.everywhere.voice ? <p className="mt-1 text-ink-2">{initial.everywhere.voice}</p> : null}
            {initial.everywhere.reply ? <p className="mt-1 text-ink-2">Answering members: {initial.everywhere.reply}</p> : null}
            {initial.everywhere.avoid ? <p className="mt-1 text-ink-2">Never mention: {initial.everywhere.avoid}</p> : null}
          </div>
        ) : null}

        <TextArea
          label="How they should sound, and what to talk about"
          name="voice"
          value={voice}
          onChange={(event) => setVoice(event.target.value)}
          maxLength={VOICE_MAX}
          rows={5}
          placeholder="Most members here are new to trading. Keep things simple, friendly and practical. Talk about gold and forex more than crypto. Explain terms the first time they come up."
          hint={`Tone, focus, the kind of members to expect. ${voice.length}/${VOICE_MAX}`}
        />
        <TextArea
          label="How to answer members' posts and questions"
          name="reply"
          value={reply}
          onChange={(event) => setReply(event.target.value)}
          maxLength={REPLY_MAX}
          rows={4}
          placeholder="Answer what they actually asked, in two or three sentences. Beginners get plain steps, not jargon. When it helps, end with a short question back so the conversation goes on."
          hint={`Used only when a profile replies to a member. ${reply.length}/${REPLY_MAX}`}
        />
        <TextArea
          label="Never mention"
          name="avoid"
          value={avoid}
          onChange={(event) => setAvoid(event.target.value)}
          maxLength={AVOID_MAX}
          rows={2}
          placeholder="Competitors by name, religion, crude jokes"
          hint={`Subjects, names or words to leave out. ${avoid.length}/${AVOID_MAX}`}
        />

        <div className="rounded-xl border border-line px-4 py-3">
          <p className="flex items-center gap-2 font-semibold text-ink">
            <ShieldCheck size={17} aria-hidden="true" /> Always applies, whatever the notes say
          </p>
          <ul className="mt-2 space-y-1.5 text-[0.9375rem] text-ink-2">
            {initial.rules.map((rule) => (
              <li key={rule} className="flex gap-2">
                <span aria-hidden="true" className="mt-[0.6em] size-1 shrink-0 rounded-full bg-ink-3" />
                {rule}
              </li>
            ))}
          </ul>
        </div>

        {message ? <Notice tone={message.tone === "good" ? "good" : "bad"}>{message.text}</Notice> : null}

        <div className="flex flex-wrap gap-2">
          <Button onClick={save} disabled={busy !== null || !changed}>
            {busy === "save" ? "Saving…" : "Save notes"}
          </Button>
          <Button variant="outline" onClick={() => tryOut(true)} disabled={busy !== null}>
            <Sparkles size={16} aria-hidden="true" /> {busy === "samples" ? "Writing…" : "Write three samples"}
          </Button>
          <Button variant="ghost" onClick={() => (showPrompt ? setShowPrompt(false) : tryOut(false))} disabled={busy !== null}>
            {showPrompt ? "Hide the instructions" : busy === "prompt" ? "Loading…" : "See exactly what the writer is told"}
          </Button>
        </div>
        <p className="-mt-2 text-[0.875rem] text-ink-3">Samples and instructions use the notes as typed above, saved or not. Samples cost three small AI requests.</p>

        {preview?.writer === "built-in" ? (
          <Notice tone="info">
            No AI writer is connected {where}, so posts come from the built-in phrase list, which does not read notes. Connect one under AI and email to use them.
          </Notice>
        ) : null}

        {preview && preview.samples.length > 0 ? (
          <ul className="space-y-2.5" aria-label="Samples">
            {preview.samples.map((sample) => (
              <li key={sample.label} className="rounded-xl border border-line px-4 py-3">
                <p className="flex flex-wrap items-center gap-2 text-[0.875rem] font-semibold text-ink-3">
                  {sample.label}
                  {sample.kept ? (
                    <span className="inline-flex items-center gap-1 text-ink-2">
                      <Check size={14} aria-hidden="true" /> Would be posted
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1 text-danger">
                      <Cross size={14} aria-hidden="true" /> Would be thrown away: {sample.reason}
                    </span>
                  )}
                </p>
                <p className="mt-1 whitespace-pre-wrap break-words text-ink">{sample.text}</p>
              </li>
            ))}
          </ul>
        ) : null}

        {showPrompt && preview ? (
          <pre className="max-h-[420px] overflow-auto whitespace-pre-wrap break-words rounded-xl bg-surface p-4 font-mono text-[0.8125rem] leading-relaxed text-ink-2">{preview.instructions}</pre>
        ) : null}
      </div>
    </Panel>
  );
}
