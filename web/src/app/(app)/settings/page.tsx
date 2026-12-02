import type { Metadata } from "next";
import { Suspense } from "react";
import { getMe } from "@/lib/api";
import { PageHeader } from "@/components/page-header";
import { RowSkeletons } from "@/components/skeletons";
import { ThemePicker } from "@/components/theme";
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

      <section aria-labelledby="settings-display" className="border-b border-line px-4 py-5">
        <h2 id="settings-display" className="text-lg font-bold">
          Display
        </h2>
        <p className="mb-3 mt-0.5 text-ink-2">Applies on this device.</p>
        <ThemePicker />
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
