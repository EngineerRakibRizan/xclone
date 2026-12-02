import type { Metadata } from "next";
import { Logo } from "@/components/logo";
import { PlatformLoginForm } from "./login-form";

export const metadata: Metadata = { title: "Dashboard sign-in", robots: { index: false } };

export default function PlatformLoginPage() {
  return (
    <div className="mx-auto flex min-h-dvh w-full max-w-[400px] flex-col justify-center px-6">
      <Logo />
      <h1 className="mt-10 text-[1.9rem] font-extrabold leading-tight tracking-[-0.02em] text-ink">Platform dashboard</h1>
      <p className="mb-6 mt-1 text-ink-2">For the people who run the platform. Community members sign in at their community&rsquo;s own address.</p>
      <PlatformLoginForm />
    </div>
  );
}
