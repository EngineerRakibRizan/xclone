import type { Metadata } from "next";
import Link from "next/link";
import { Bookmark, ChevronRight } from "lucide-react";
import { Suspense } from "react";
import { getMe } from "@/lib/api";
import { PageHeader } from "@/components/page-header";
import { RowSkeletons } from "@/components/skeletons";
import { ThemePicker } from "@/components/theme";
import { ChangePassword } from "./change-password";
import { ConfirmEmail } from "./confirm-email";
import { ProfileForm } from "./profile-form";
import { SignOutButton } from "./sign-out-button";

export const metadata: Metadata = { title: "Settings" };

export default function SettingsPage() {
  return (
    <>
      <PageHeader title="Settings" back={false} />

      <section aria-labelledby="settings-profile" className="border-b border-line px-4 py-5">
        <h2 id="settings-profile" className="text-lg font-bold">
          Profile
        </h2>
        <Suspense fallback={<RowSkeletons count={4} />}>
          <Profile />
        </Suspense>
      </section>

      {/* On a phone the bottom bar has no room for it, so it is reached from here. */}
      <Link href="/bookmarks" className="flex items-center gap-3 border-b border-line px-4 py-4 font-semibold text-ink transition-colors hover:bg-ink/[0.03] sm:hidden">
        <Bookmark size={20} aria-hidden="true" /> Bookmarks
        <ChevronRight size={18} className="ml-auto text-ink-3" aria-hidden="true" />
      </Link>

      <section aria-labelledby="settings-display" className="border-b border-line px-4 py-5">
        <h2 id="settings-display" className="text-lg font-bold">
          Display
        </h2>
        <p className="mb-3 mt-0.5 text-ink-2">Applies on this device.</p>
        <ThemePicker />
      </section>

      <section aria-labelledby="settings-password" className="border-b border-line px-4 py-5">
        <h2 id="settings-password" className="mb-3 text-lg font-bold">
          Password
        </h2>
        <ChangePassword />
      </section>

      <section aria-labelledby="settings-account" className="px-4 py-5">
        <h2 id="settings-account" className="mb-3 text-lg font-bold">
          Account
        </h2>
        <SignOutButton />
      </section>
    </>
  );
}

async function Profile() {
  const me = await getMe();
  return (
    <>
      {me.email_verified ? null : <ConfirmEmail email={me.email} />}
      <ProfileForm me={me} />
    </>
  );
}
