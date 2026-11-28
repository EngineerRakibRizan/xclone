import Link from "next/link";
import { BrandLogo } from "@/components/brand";
import { buttonClass } from "@/components/ui";

export default function NotFound() {
  return (
    <div className="mx-auto flex min-h-dvh max-w-md flex-col items-start justify-center px-6">
      <BrandLogo />
      <h1 className="mt-8 text-3xl font-extrabold tracking-tight text-ink">This page doesn&rsquo;t exist</h1>
      <p className="mt-2 text-ink-2">The link may be old, or the post or account may have been removed.</p>
      <Link href="/home" className={`${buttonClass("primary")} mt-6`}>
        Go to your feed
      </Link>
    </div>
  );
}
