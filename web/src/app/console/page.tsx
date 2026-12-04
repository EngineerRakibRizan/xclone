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
        description="Private messages members send to AI accounts. You answer through the AI profile, and the member sees each answer marked as human-assisted."
      />
      <Console me={{ id: me.id, name: me.name }} initialSummary={summary.data} initialList={list.data} />
    </>
  );
}
