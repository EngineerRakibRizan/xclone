import { x } from "./client";

/**
 * Tells the server which posts the reader has had on screen. Ids are sent
 * together every couple of seconds, and each post is reported once per page
 * load. The server decides what counts.
 */
const reported = new Set<number>();
const waiting: number[] = [];
let timer: ReturnType<typeof setTimeout> | null = null;

function send() {
  timer = null;
  const ids = waiting.splice(0, 60);
  if (ids.length === 0) return;

  // A lost report only means a view is not counted, so failures are ignored.
  x("/posts/views", { method: "POST", body: { ids } }).catch(() => null);

  if (waiting.length > 0) {
    timer = setTimeout(send, 2000);
  }
}

export function reportView(id: number) {
  if (reported.has(id)) return;
  reported.add(id);
  waiting.push(id);
  timer ??= setTimeout(send, 2000);
}
