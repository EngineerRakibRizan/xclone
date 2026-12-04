import { api, getMe } from "@/lib/api";
import type { ConsoleRow, ConsoleSummary, PageMeta } from "@/lib/types";
import { PageHead } from "@/components/admin/kit";
import { Console } from "./console";

export default async function ConsolePage() {
  const [me, summary, list] = await Promise.all([
    getMe(),
    api<{ data: ConsoleSummary }>("/console/summary"),
    api<{ data: ConsoleRow[]; meta: PageMeta }>("/console/conversations?filter=waiting"),
  ]);

  return (
    <>
      <PageHead
        title="Operator console"
        description="Private messages members send to the profiles your team manages. You answer through the profile, and the member is told the team answers these messages."
      />
      <Console me={{ id: me.id, name: me.name }} initialSummary={summary.data} initialList={list.data} />
    </>
  );
}
