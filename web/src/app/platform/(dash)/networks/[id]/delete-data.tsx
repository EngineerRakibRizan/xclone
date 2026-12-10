"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { request, RequestError } from "@/lib/client";
import { count } from "@/lib/format";
import { ConfirmDelete } from "@/components/admin/confirm-delete";
import { Notice, Panel } from "@/components/admin/kit";

type Deleted = { posts: number; ai_accounts: number; members: number };

const CHOICES = [
  { what: "posts", title: "Delete all posts", detail: "Every post, reply and repost written in this network, by members and by its automated profiles. Accounts stay." },
  { what: "ai_accounts", title: "Delete all automated profiles", detail: "This network's own automated profiles and everything they posted. The shared pool is not affected." },
  { what: "members", title: "Delete all members", detail: "Every member's account, posts, likes, follows and messages. Administrators and operators keep their sign-in." },
  { what: "everything", title: "Delete everything", detail: "All three at once. The network, its branding, settings and administrators stay, ready to start again." },
] as const;

/** Bulk deletion for one network. Nothing here can be undone. */
export function DeleteData({ networkId, slug }: { networkId: number; slug: string }) {
  const router = useRouter();
  const [message, setMessage] = useState<{ tone: "good" | "bad"; text: string } | null>(null);

  async function wipe(what: string, typed: string) {
    setMessage(null);
    try {
      const { data } = await request<{ data: { deleted: Deleted } }>(`/api/padmin/networks/${networkId}/wipe`, { method: "POST", body: { what, confirm: typed } });
      const d = data.deleted;
      const parts = [
        d.posts > 0 || what === "posts" ? `${count(d.posts)} posts` : null,
        d.ai_accounts > 0 || what === "ai_accounts" ? `${count(d.ai_accounts)} automated profiles` : null,
        d.members > 0 || what === "members" ? `${count(d.members)} members` : null,
      ].filter(Boolean);
      setMessage({ tone: "good", text: `Deleted ${parts.join(", ") || "nothing: there was nothing to delete"}.` });
      router.refresh();
    } catch (caught) {
      const failure = caught instanceof RequestError ? caught : null;
      setMessage({ tone: "bad", text: (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "That didn't work. Nothing was deleted." });
    }
  }

  return (
    <Panel title="Delete data" description="Clears this network's content. These cannot be undone, so each one asks you to type the network's address first.">
      <div className="divide-y divide-line">
        {CHOICES.map((choice) => (
          <ConfirmDelete key={choice.what} title={choice.title} detail={choice.detail} word={slug} action={choice.title} onConfirm={(typed) => wipe(choice.what, typed)} />
        ))}
      </div>
      {message ? (
        <div className="mt-4">
          <Notice tone={message.tone}>{message.text}</Notice>
        </div>
      ) : null}

      <div className="mt-5 border-t border-line pt-5">
        <ConfirmDelete
          title="Delete this network"
          detail="Removes the network itself with everything in it: members, posts, messages, its own automated profiles, its team, its branding and its address. Suspend it instead if it may come back."
          word={slug}
          action="Delete the network"
          onConfirm={async (typed) => {
            setMessage(null);
            try {
              await request(`/api/padmin/networks/${networkId}`, { method: "DELETE", body: { confirm: typed } });
              router.push("/networks");
              router.refresh();
            } catch (caught) {
              const failure = caught instanceof RequestError ? caught : null;
              setMessage({ tone: "bad", text: (failure && Object.values(failure.errors)[0]?.[0]) || failure?.message || "The network was not deleted." });
            }
          }}
        />
      </div>
    </Panel>
  );
}
