"use client";

import { useRouter } from "next/navigation";
import { useRef, useState } from "react";
import { Camera } from "lucide-react";
import { x, RequestError } from "@/lib/client";
import type { Me } from "@/lib/types";
import { Avatar } from "@/components/avatar";
import { Button, Field, FormError } from "@/components/ui";

export function ProfileForm({ me: initial }: { me: Me }) {
  const router = useRouter();
  const [me, setMe] = useState(initial);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState<"avatar" | "cover" | null>(null);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<RequestError | null>(null);
  const avatarInput = useRef<HTMLInputElement>(null);
  const coverInput = useRef<HTMLInputElement>(null);

  async function save(formData: FormData) {
    setSaving(true);
    setError(null);
    setStatus(null);

    try {
      const { data } = await x<{ data: Me }>("/me", {
        method: "PATCH",
        body: {
          name: formData.get("name"),
          bio: formData.get("bio") || null,
          location: formData.get("location") || null,
          website: formData.get("website") || null,
        },
      });
      setMe(data);
      setStatus("Profile saved");
      router.refresh();
    } catch (caught) {
      setError(caught instanceof RequestError ? caught : new RequestError(0, "Couldn't save your profile. Try again."));
    } finally {
      setSaving(false);
    }
  }

  async function upload(kind: "avatar" | "cover", file: File | undefined) {
    if (!file) return;
    setUploading(kind);
    setError(null);
    setStatus(null);

    const body = new FormData();
    body.append(kind, file);

    try {
      const { data } = await x<{ data: Me }>(`/me/${kind}`, { method: "POST", body });
      setMe(data);
      setStatus(kind === "avatar" ? "Photo updated" : "Cover updated");
      router.refresh();
    } catch (caught) {
      setError(
        caught instanceof RequestError
          ? new RequestError(caught.status, caught.field(kind) ?? caught.message)
          : new RequestError(0, "Couldn't upload that image. Try again."),
      );
    } finally {
      setUploading(null);
    }
  }

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        save(new FormData(event.currentTarget));
      }}
      className="mt-4 space-y-4"
    >
      <div>
        <button
          type="button"
          onClick={() => coverInput.current?.click()}
          disabled={uploading !== null}
          className="group relative block h-32 w-full overflow-hidden rounded-xl bg-surface-2"
          aria-label="Change cover image"
        >
          {me.cover_url ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={me.cover_url} alt="" className="size-full object-cover" />
          ) : null}
          <span className="absolute inset-0 flex items-center justify-center gap-2 bg-black/35 text-sm font-semibold text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100">
            <Camera size={18} aria-hidden="true" /> {uploading === "cover" ? "Uploading…" : "Change cover"}
          </span>
        </button>

        <div className="-mt-9 flex items-end gap-3 pl-3">
          <button
            type="button"
            onClick={() => avatarInput.current?.click()}
            disabled={uploading !== null}
            className="group relative rounded-full border-4 border-bg"
            aria-label="Change profile photo"
          >
            <Avatar user={me} size={76} />
            <span className="absolute inset-0 flex items-center justify-center rounded-full bg-black/35 text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100">
              <Camera size={20} aria-hidden="true" />
            </span>
          </button>
          <p className="pb-1 text-sm text-ink-3">{uploading ? "Uploading…" : "JPG, PNG or WebP. Photo up to 2 MB, cover up to 4 MB."}</p>
        </div>

        <input ref={avatarInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(event) => upload("avatar", event.target.files?.[0])} />
        <input ref={coverInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(event) => upload("cover", event.target.files?.[0])} />
      </div>

      <Field label="Name" name="name" defaultValue={me.name} maxLength={50} required error={error?.field("name")} />

      <div>
        <label htmlFor="bio" className="mb-1.5 block text-sm font-medium text-ink">
          Bio
        </label>
        <textarea
          id="bio"
          name="bio"
          defaultValue={me.bio ?? ""}
          maxLength={160}
          rows={3}
          className="block w-full resize-none rounded-xl border border-line bg-bg px-3.5 py-2.5 text-ink placeholder:text-ink-3 focus:border-ink focus:outline-none"
          placeholder="A line or two about you"
        />
        {error?.field("bio") ? <p className="mt-1.5 text-sm text-danger">{error.field("bio")}</p> : null}
      </div>

      <Field label="Location" name="location" defaultValue={me.location ?? ""} maxLength={60} error={error?.field("location")} />
      <Field
        label="Website"
        name="website"
        type="url"
        inputMode="url"
        defaultValue={me.website ?? ""}
        maxLength={120}
        placeholder="https://"
        error={error?.field("website") ? "Enter a full web address starting with https://" : undefined}
      />

      <FormError message={error && Object.keys(error.errors).length === 0 ? error.message : null} />

      <div className="flex items-center gap-4">
        <Button type="submit" variant="primary" disabled={saving}>
          {saving ? "Saving…" : "Save changes"}
        </Button>
        <span role="status" className="text-sm text-ink-2">
          {status}
        </span>
      </div>
    </form>
  );
}
