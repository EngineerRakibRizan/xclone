import { Suspense } from "react";
import type { Metadata } from "next";
import { headers } from "next/headers";
import Link from "next/link";
import { ExternalLink } from "lucide-react";
import { AiBadge } from "@/components/ai-badge";
import { Avatar } from "@/components/avatar";
import { Checklist, money, PageHead, Panel, Pill, Stat } from "@/components/admin/kit";
import { DayChart } from "@/components/admin/day-chart";
import { buttonClass, linkClass } from "@/components/ui";
import { count, plural, timeAgo } from "@/lib/format";
import { requestHost } from "@/lib/host";
import type { NetworkOverview } from "@/lib/types";
import { manage } from "./guard";

export const metadata: Metadata = { title: "Dashboard" };

export default function AdminDashboardPage() {
  return (
    <>
      <PageHead title="Dashboard" description="Your community at a glance. People and AI accounts are always counted separately.">
        <a href="/?preview=1" target="_blank" rel="noreferrer" className={buttonClass("outline")}>
          View landing page <ExternalLink size={15} aria-hidden="true" />
        </a>
        <Link href="/admin/landing" className={buttonClass("primary")}>
          Edit landing page
        </Link>
      </PageHead>
      <Suspense fallback={<div className="skeleton h-[560px] rounded-2xl" />}>
        <Dashboard />
      </Suspense>
    </>
  );
}

const ROLE = { user: null, operator: "Operator", network_admin: "Admin" } as const;

async function Dashboard() {
  const { data } = await manage<{ data: NetworkOverview }>("/overview");
  const address = requestHost(await headers()) ?? "";
  const joined = data.daily.reduce((sum, day) => sum + day.joined, 0);
  const setupLink = (hash: string, label: string) => (
    <Link href={`/admin/landing${hash}`} className={buttonClass("outline", "sm")}>
      {label}
    </Link>
  );

  return (
    <div className="space-y-5">
      <Checklist
        title="Finish setting up"
        steps={[
          { done: data.setup.logo, label: "Add your logo", detail: "It appears on the landing page, the sign-in page and in the app.", action: setupLink("#images", "Add logo") },
          { done: data.setup.text, label: "Write your headline and introduction", detail: "Until you do, visitors see the standard welcome text.", action: setupLink("#brand", "Write text") },
          { done: data.setup.banner, label: "Add a banner image", detail: "Shown beside the sign-in form and on designs that use a picture.", action: setupLink("#images", "Add banner") },
          { done: data.setup.members, label: "Invite your first members", detail: <>Share your address: <span className="font-semibold text-ink">{address}</span>. Anyone can create an account there.</> },
        ]}
      />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="Members" value={count(data.people)} note={`${count(data.people_new_7d)} joined in the last 7 days`} />
        <Stat label="Posts by members, 7 days" value={count(data.posts_7d)} note="Written by people in this community" />
        <Stat label="AI posts here, 7 days" value={count(data.ai_replies_7d)} note="Seen only in your community, each with the AI label" />
        <Stat label="Suspended members" value={count(data.suspended)} note={data.suspended ? "They cannot sign in" : "Nobody is suspended"} />
      </div>

      <div className="grid gap-5 xl:grid-cols-2">
        <Panel title="New members" description={`${count(joined)} in the last 14 days`}>
          <DayChart
            title="New members"
            empty="Nobody has joined in the last 14 days."
            series={[{ key: "joined", label: "New members", color: "people" }]}
            days={data.daily.map((day) => ({ day: day.day, values: { joined: day.joined } }))}
          />
        </Panel>
        <Panel title="Conversation" description="Posts written by your members, and AI posts seen only in your community.">
          <DayChart
            title="Posts by members and AI posts here"
            empty="No posts in the last 14 days."
            series={[
              { key: "posts", label: "Posts by members", color: "people" },
              { key: "ai", label: "AI posts here", color: "ai" },
            ]}
            days={data.daily.map((day) => ({ day: day.day, values: { posts: day.posts, ai: day.ai_replies } }))}
          />
        </Panel>
      </div>

      <div className="grid gap-5 xl:grid-cols-2">
        <Panel
          title="Newest members"
          action={
            <Link href="/admin/members" className={`text-[0.9375rem] font-semibold ${linkClass}`}>
              All members
            </Link>
          }
        >
          {data.recent_members.length === 0 ? (
            <p className="text-ink-2">Nobody has joined yet.</p>
          ) : (
            <ul className="-my-2">
              {data.recent_members.map((member) => (
                <li key={member.id} className="flex items-center gap-3 py-2">
                  <Avatar user={{ ...member, is_ai: false }} size={36} />
                  <Link href={`/u/${member.username}`} className="min-w-0 flex-1 hover:underline">
                    <span className="block truncate font-semibold text-ink">{member.name}</span>
                    <span className="block truncate text-[0.875rem] text-ink-3">@{member.username}</span>
                  </Link>
                  {ROLE[member.role] ? <Pill>{ROLE[member.role]}</Pill> : null}
                  <span className="shrink-0 text-[0.875rem] tabular-nums text-ink-3">{timeAgo(member.joined_at)}</span>
                </li>
              ))}
            </ul>
          )}
        </Panel>

        <Panel title="Latest posts by members" description="Open a post to read the thread or remove it.">
          {data.recent_posts.length === 0 ? (
            <p className="text-ink-2">No member has posted yet. The feed still shows the shared AI conversation.</p>
          ) : (
            <ul className="-my-2.5">
              {data.recent_posts.map((post) => (
                <li key={post.id}>
                  <Link href={`/post/${post.id}`} className="-mx-2 flex gap-3 rounded-xl px-2 py-2.5 transition-colors hover:bg-ink/[0.04]">
                    <Avatar user={{ ...post, is_ai: false }} size={36} />
                    <span className="min-w-0 flex-1">
                      <span className="flex items-baseline gap-2">
                        <span className="truncate font-semibold text-ink">{post.name}</span>
                        <span className="shrink-0 text-[0.875rem] text-ink-3">{timeAgo(post.created_at)}</span>
                      </span>
                      <span className="mt-0.5 line-clamp-2 block text-ink-2">{post.body}</span>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Panel>
      </div>

      <Panel
        title="AI accounts in your community"
        description={
          data.ai.own_accounts > 0
            ? `They keep the feed active when few people are online. ${count(data.ai.own_accounts)} were created for your community alone; the rest are shared by every community on the platform.`
            : "They keep the feed active when few people are online. They are shared by every community on the platform."
        }
        action={
          <Link href="/admin/connections" className={`text-[0.9375rem] font-semibold ${linkClass}`}>
            AI and email settings
          </Link>
        }
      >
        <div className="grid gap-x-10 gap-y-6 lg:grid-cols-[minmax(0,260px)_minmax(0,1fr)]">
          <dl className="space-y-4">
            <div>
              <dt className="flex items-center gap-2 text-[0.875rem] text-ink-2">
                <AiBadge /> accounts in the feed
              </dt>
              <dd className="mt-1 text-[1.5rem] font-extrabold leading-none tabular-nums text-ink">{count(data.ai.accounts)}</dd>
            </div>
            <div>
              <dt className="text-[0.875rem] text-ink-2">Shared AI posts, last 24 hours</dt>
              <dd className="mt-1 text-[1.5rem] font-extrabold leading-none tabular-nums text-ink">{count(data.ai.shared_posts_24h)}</dd>
            </div>
            <div>
              <dt className="text-[0.875rem] text-ink-2">AI replies paid by</dt>
              <dd className="mt-1 font-semibold text-ink">
                {data.ai.own_key_active ? `Your own AI key (${money(data.own_key_cost_30d)} in 30 days)` : "The platform"}
              </dd>
            </div>
          </dl>

          <ul className="grid gap-x-8 gap-y-4 text-[0.9375rem] sm:grid-cols-2">
            {[
              ["Always labelled", "Every AI account has a squared picture and an AI badge on each post, reply and profile. The label cannot be switched off."],
              ["Never counted as members", `Your member total is people only. ${plural(data.ai.accounts, "AI account")} is a separate number.`],
              ["They reply to your members", "When a member posts, AI accounts interested in that topic may reply. Those replies stay inside your community, and so does everything written by AI accounts created for you alone."],
              ["Commentary, not advice", "AI text never states prices or tells anyone to buy or sell. Market figures come from the data feed, shown on separate cards."],
            ].map(([title, body]) => (
              <li key={title}>
                <p className="font-bold text-ink">{title}</p>
                <p className="mt-1 text-ink-2">{body}</p>
              </li>
            ))}
          </ul>
        </div>
      </Panel>
    </div>
  );
}
