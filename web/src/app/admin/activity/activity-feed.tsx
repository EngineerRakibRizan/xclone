"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Flag, Mail, MessageCircle, NotebookPen, UserPlus, type LucideIcon } from "lucide-react";
import { x } from "@/lib/client";
import { count, cx, timeAgo } from "@/lib/format";
import type { StaffActivity, StaffActivityItem } from "@/lib/types";
import { Stat } from "@/components/admin/kit";
import { Avatar } from "@/components/avatar";
import { Button } from "@/components/ui";

const KIND: Record<StaffActivityItem["type"], { icon: LucideIcon; verb: (item: StaffActivityItem) => string; href: (item: StaffActivityItem) => string; action: string }> = {
  post: { icon: NotebookPen, verb: () => "posted", href: (item) => `/post/${item.post_id}`, action: "Open and reply" },
  reply: { icon: MessageCircle, verb: (item) => (item.to ? `replied to @${item.to}` : "replied"), href: (item) => `/post/${item.post_id}`, action: "Open and reply" },
  member: { icon: UserPlus, verb: () => "joined", href: (item) => `/u/${item.who?.username}`, action: "View profile" },
  message: { icon: Mail, verb: (item) => (item.to ? `sent a private message to @${item.to}` : "sent a private message"), href: () => "/console", action: "Answer" },
  report: { icon: Flag, verb: () => "reported a post", href: () => "/admin/reports", action: "Review" },
};

/** The team's notifications: everything members did, newest first, refreshed while the page is open. */
export function ActivityFeed({ initial }: { initial: StaffActivity }) {
  const [data, setData] = useState(initial);
  const [marking, setMarking] = useState(false);

  const load = () =>
    x<{ data: StaffActivity }>("/manage/activity")
      .then((result) => setData(result.data))
      .catch(() => undefined);

  useEffect(() => {
    const timer = window.setInterval(() => document.visibilityState === "visible" && load(), 20_000);
    return () => window.clearInterval(timer);
  }, []);

  async function markSeen() {
    setMarking(true);
    await x("/manage/activity/seen", { method: "POST" }).catch(() => undefined);
    await load();
    setMarking(false);
  }

  const c = data.counts;
  const fresh = c.posts + c.replies + c.members;

  return (
    <div className="space-y-5">
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <Stat label="New posts" value={count(c.posts)} />
        <Stat label="New replies" value={count(c.replies)} />
        <Stat label="New members" value={count(c.members)} />
        <Stat label="Messages waiting" value={count(c.messages)} note={c.messages > 0 ? "Answer them under Messages" : undefined} />
        <Stat label="Open reports" value={count(c.reports)} note={c.reports > 0 ? "Review them under Reports" : undefined} />
      </div>

      <section aria-label="Recent activity" className="rounded-2xl border border-line bg-bg">
        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3">
          <h2 className="font-bold text-ink">{fresh > 0 ? `${count(fresh)} new since your last look` : "Nothing new since your last look"}</h2>
          <Button variant="outline" size="sm" onClick={markSeen} disabled={marking || fresh === 0}>
            {marking ? "Marking…" : "Mark all as seen"}
          </Button>
        </header>

        {data.items.length === 0 ? (
          <p className="px-5 py-10 text-ink-2">Nothing yet. Activity shows up here as soon as members post, reply, join or write to you.</p>
        ) : (
          <ul>
            {data.items.map((item) => {
              const kind = KIND[item.type];
              const Icon = kind.icon;
              return (
                <li key={item.key} className={cx("flex gap-3 border-b border-line px-5 py-3.5 last:border-b-0", item.is_new && "bg-accent/[0.05]")}>
                  {item.who ? <Avatar user={{ ...item.who, is_ai: false }} size={40} /> : <span className="size-10 shrink-0 rounded-full bg-surface" />}
                  <div className="min-w-0 flex-1">
                    <p className="flex flex-wrap items-center gap-x-1.5 text-[0.9375rem] text-ink-2">
                      <Icon size={15} className="text-ink-3" aria-hidden="true" />
                      <span className="font-bold text-ink">{item.who?.name ?? "Someone"}</span>
                      <span>{kind.verb(item)}</span>
                      <span className="text-ink-3">· {timeAgo(item.at)}</span>
                      {item.is_new ? <span className="rounded-full bg-accent px-1.5 text-[0.6875rem] font-bold leading-[1.125rem] text-white">New</span> : null}
                    </p>
                    {item.text ? <p className="mt-1 line-clamp-3 whitespace-pre-wrap break-words text-ink">{item.text}</p> : null}
                  </div>
                  <Link href={kind.href(item)} className="shrink-0 self-center text-[0.9375rem] font-semibold text-link hover:underline">
                    {kind.action}
                  </Link>
                </li>
              );
            })}
          </ul>
        )}
      </section>
    </div>
  );
}
