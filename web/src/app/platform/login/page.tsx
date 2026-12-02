import type { Metadata } from "next";
import { PlatformAside } from "@/components/auth-aside";
import { AuthShell } from "@/components/auth-shell";
import { PlatformLoginForm } from "./login-form";

export const metadata: Metadata = { title: "Dashboard sign-in", robots: { index: false } };

export default function PlatformLoginPage() {
  return (
    <AuthShell
      title="Platform dashboard"
      lead="For the people who run the platform. Community members sign in at their community&rsquo;s own address."
      aside={<PlatformAside />}
    >
      <PlatformLoginForm />
    </AuthShell>
  );
}
