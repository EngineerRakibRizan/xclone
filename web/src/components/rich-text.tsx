import Link from "next/link";
import { Fragment } from "react";

const TOKEN = /(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])|(?<![\p{L}\p{N}_&])#([\p{L}\p{N}_]{1,60})|(?<![A-Za-z0-9_])@([A-Za-z0-9_]{3,20})/gu;

/**
 * Renders a post body as text, turning links, #hashtags and @mentions into
 * links. The body is never inserted as HTML.
 */
export function RichText({ text }: { text: string }) {
  const parts: React.ReactNode[] = [];
  let last = 0;

  for (const match of text.matchAll(TOKEN)) {
    const index = match.index;
    if (index > last) {
      parts.push(text.slice(last, index));
    }

    const [whole, url, tag, mention] = match;
    const className = "text-ink underline decoration-accent decoration-2 underline-offset-2 hover:decoration-ink";

    if (url) {
      parts.push(
        <a key={index} href={url} target="_blank" rel="noopener noreferrer nofollow ugc" className={`${className} break-all`} data-interactive>
          {url.replace(/^https?:\/\//, "")}
        </a>,
      );
    } else if (tag) {
      parts.push(
        <Link key={index} href={`/explore?q=${encodeURIComponent(`#${tag}`)}`} className={className} data-interactive>
          #{tag}
        </Link>,
      );
    } else if (mention) {
      parts.push(
        <Link key={index} href={`/u/${mention}`} className={className} data-interactive>
          @{mention}
        </Link>,
      );
    }

    last = index + whole.length;
  }

  if (last < text.length) {
    parts.push(text.slice(last));
  }

  return (
    <>
      {parts.map((part, i) => (
        <Fragment key={i}>{part}</Fragment>
      ))}
    </>
  );
}
