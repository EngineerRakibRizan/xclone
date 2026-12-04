import { Suspense } from "react";
import type { Metadata } from "next";
import Link from "next/link";
import { adminApi } from "@/lib/admin-api";
import { count, timeAgo } from "@/lib/format";
import type { MessagingMonitor } from "@/lib/types";
import { Notice, PageHead, Pill, Stat } from "@/components/admin/kit";

export const metadata: Metadata = { title: "Messages" };

export default function MessagesMonitorPage() {
  return (
    <>
      <PageHead
        title="Messages"
        description="How private messaging is going on each network. You see numbers and waiting times; what people wrote stays between them and the network's operators."
      />
      <Suspense fallback={<div className="skeleton h-[420px] rounded-2xl" />}>
        <Monitor />
      </Suspense>
    </>
  );
}

async function Monitor() {
  const { data } = await adminApi<{ data: MessagingMonitor }>("/messages");
  const { totals } = data;
  const unstaffed = data.networks.filter((network) => network.waiting > 0 && network.operators === 0);

  return (
    <div className="space-y-5">
      {unstaffed.length > 0 ? (
        <Notice tone="bad">
          {unstaffed.map((network) => network.name).join(", ")} {unstaffed.length === 1 ? "has" : "have"} members waiting and nobody who can answer. Make someone an operator on the Users page.
        </Notice>
      ) : null}

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="Waiting for an operator" value={count(totals.waiting)} note={totals.oldest_waiting_since ? `Longest wait: ${timeAgo(totals.oldest_waiting_since)}` : "Nobody is waiting"} />
        <Stat label="Waiting, not assigned" value={count(totals.unassigned)} note="No operator has picked these up" />
        <Stat label="Operator replies, 7 days" value={count(totals.operator_replies_7d)} note={`To ${count(totals.messages_to_ai_7d)} messages sent to AI accounts`} />
        <Stat label="Messages between people, 7 days" value={count(totals.member_messages_7d)} note="Counted only. Nobody but the two can read them." />
      </div>

      <section aria-label="Messaging by network" className="rounded-2xl border border-line bg-bg">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[880px] text-left text-[0.9375rem]">
            <thead>
              <tr className="border-b border-line text-[0.8125rem] text-ink-3">
                <th scope="col" className="px-5 py-3 font-medium">Network</th>
                <th scope="col" className="px-3 py-3 text-right font-medium">Operators</th>
                <th scope="col" className="px-3 py-3 text-right font-medium">Waiting</th>
                <th scope="col" className="px-3 py-3 font-medium">Longest wait</th>
                <th scope="col" className="px-3 py-3 text-right font-medium">Conversations with AI accounts</th>
                <th scope="col" className="px-3 py-3 text-right font-medium">Operator replies, 7 days</th>
                <th scope="col" className="px-5 py-3 text-right font-medium">Between people, 7 days</th>
              </tr>
            </thead>
            <tbody>
              {data.networks.map((network) => (
                <tr key={network.id} className="border-b border-line last:border-b-0">
                  <th scope="row" className="px-5 py-3 font-semibold text-ink">
                    <Link href={`/networks/${network.id}`} className="hover:underline">
                      {network.name}
                    </Link>
                    {network.status === "suspended" ? <span className="ml-2"><Pill tone="bad">Suspended</Pill></span> : null}
                  </th>
                  <td className={`px-3 py-3 text-right tabular-nums ${network.operators === 0 ? "text-danger" : "text-ink"}`}>{count(network.operators)}</td>
                  <td className="px-3 py-3 text-right tabular-nums text-ink">
                    {count(network.waiting)}
                    {network.unassigned > 0 ? <span className="text-ink-3"> ({count(network.unassigned)} unassigned)</span> : null}
                  </td>
                  <td className="px-3 py-3 text-ink-2">{network.oldest_waiting_since ? timeAgo(network.oldest_waiting_since) : "None"}</td>
                  <td className="px-3 py-3 text-right tabular-nums text-ink">{count(network.ai_conversations)}</td>
                  <td className="px-3 py-3 text-right tabular-nums text-ink">
                    {count(network.operator_replies_7d)}
                    {network.replies_from_suggestions_7d > 0 ? <span className="text-ink-3"> ({count(network.replies_from_suggestions_7d)} from AI drafts)</span> : null}
                  </td>
                  <td className="px-5 py-3 text-right tabular-nums text-ink-2">{count(network.member_messages_7d)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {data.networks.length === 0 ? <p className="px-5 py-10 text-ink-2">There are no networks yet.</p> : null}
      </section>
    </div>
  );
}
