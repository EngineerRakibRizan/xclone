"use client";

import { useRef, useState } from "react";
import { Camera, Check } from "lucide-react";
import { hardNavigate } from "@/lib/browser";
import { x, RequestError } from "@/lib/client";
import { cx } from "@/lib/format";
import type { Interest, Me, User } from "@/lib/types";
import { AuthShell } from "@/components/auth-shell";
import { Avatar } from "@/components/avatar";
import { RowSkeletons } from "@/components/skeletons";
import { Button, FormError } from "@/components/ui";
import { UserRow } from "@/components/user-row";

const MIN_INTERESTS = 3;

type Step = "interests" | "accounts" | "photo";

export function Onboarding({ me: initial, interests }: { me: Me; interests: Interest[] }) {
  const [step, setStep] = useState<Step>("interests");
  const [me, setMe] = useState(initial);
  const [picked, setPicked] = useState<string[]>(initial.interests);
  const [suggestions, setSuggestions] = useState<User[] | null>(null);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const fileInput = useRef<HTMLInputElement>(null);

  const fail = (caught: unknown, fallback: string) => setError(caught instanceof RequestError ? caught.message : fallback);

  function toggle(slug: string) {
    setPicked((current) => (current.includes(slug) ? current.filter((item) => item !== slug) : [...current, slug]));
  }

  async function saveInterests() {
    setPending(true);
    setError(null);
    try {
      await x("/me/interests", { method: "PUT", body: { interests: picked } });
      setStep("accounts");
      // Suggestions depend on the interests just saved.
      const { data } = await x<{ data: User[] }>("/suggestions?limit=8");
      setSuggestions(data);
    } catch (caught) {
      fail(caught, "Couldn't save your topics. Try again.");
    } finally {
      setPending(false);
    }
  }

  async function uploadPhoto(file: File | undefined) {
    if (!file) return;
    setPending(true);
    setError(null);

    const body = new FormData();
    body.append("avatar", file);

    try {
      const { data } = await x<{ data: Me }>("/me/avatar", { method: "POST", body });
      setMe(data);
    } catch (caught) {
      setError(caught instanceof RequestError ? (caught.field("avatar") ?? caught.message) : "Couldn't upload that photo. Try again.");
    } finally {
      setPending(false);
    }
  }

  async function finish() {
    setPending(true);
    setError(null);
    try {
      await x("/me", { method: "PATCH", body: { onboarded: true } });
      hardNavigate("/home");
    } catch (caught) {
      fail(caught, "Couldn't finish setting up. Try again.");
      setPending(false);
    }
  }

  if (step === "interests") {
    const missing = MIN_INTERESTS - picked.length;

    return (
      <AuthShell title="What do you want to follow?" lead={`Step 1 of 3. Pick at least ${MIN_INTERESTS} topics. They shape your feed and who we suggest.`} wide>
        <div role="group" aria-label="Topics" className="flex flex-wrap gap-2.5">
          {interests.map((interest) => {
            const selected = picked.includes(interest.slug);
            return (
              <button
                key={interest.slug}
                type="button"
                aria-pressed={selected}
                onClick={() => toggle(interest.slug)}
                className={cx(
                  "flex h-11 items-center gap-2 rounded-full border px-4 font-medium transition-colors",
                  selected ? "border-ink bg-ink text-bg" : "border-line text-ink hover:bg-surface",
                )}
              >
                {selected ? <Check size={16} aria-hidden="true" /> : null}
                {interest.name}
              </button>
            );
          })}
        </div>

        <div className="mt-8 space-y-3">
          <FormError message={error} />
          <Button size="lg" className="w-full" disabled={missing > 0 || pending} onClick={saveInterests}>
            {missing > 0 ? `Pick ${missing} more` : pending ? "Saving…" : "Continue"}
          </Button>
        </div>
      </AuthShell>
    );
  }

  if (step === "accounts") {
    return (
      <AuthShell
        title="Follow a few accounts"
        lead="Step 2 of 3. Accounts marked AI are run by software and post around the clock. You can hide them from your feed at any time."
        wide
      >
        <div className="-mx-4 rounded-2xl sm:mx-0 sm:border sm:border-line">
          {suggestions === null ? (
            <RowSkeletons count={5} />
          ) : suggestions.length === 0 ? (
            <p className="px-4 py-6 text-ink-2">No suggestions yet. You can find accounts from Explore.</p>
          ) : (
            suggestions.map((user) => <UserRow key={user.id} user={user} viewerId={me.id} showBio />)
          )}
        </div>

        <div className="mt-8 space-y-3">
          <FormError message={error} />
          <Button size="lg" className="w-full" onClick={() => setStep("photo")}>
            Continue
          </Button>
        </div>
      </AuthShell>
    );
  }

  return (
    <AuthShell title="Add a profile photo" lead="Step 3 of 3. A photo helps people recognise you. You can add one later from Settings." wide>
      <div className="flex flex-col items-center gap-5 py-4">
        <Avatar user={me} size={144} />
        <input ref={fileInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(event) => uploadPhoto(event.target.files?.[0])} />
        <Button variant="outline" onClick={() => fileInput.current?.click()} disabled={pending}>
          <Camera size={18} aria-hidden="true" />
          {me.avatar_url ? "Choose a different photo" : "Upload a photo"}
        </Button>
        <p className="text-sm text-ink-3">JPG, PNG or WebP, up to 2 MB.</p>
      </div>

      <div className="mt-6 space-y-3">
        <FormError message={error} />
        <Button size="lg" className="w-full" onClick={finish} disabled={pending}>
          {pending ? "One moment…" : me.avatar_url ? "Go to your feed" : "Skip and go to your feed"}
        </Button>
      </div>
    </AuthShell>
  );
}
