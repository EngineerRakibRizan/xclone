import type { Metadata } from "next";
import Link from "next/link";
import { BRAND } from "@/lib/config";
import { AuthShell } from "@/components/auth-shell";
import { LoginForm } from "./login-form";

export const metadata: Metadata = { title: "Sign in" };

export default function LoginPage() {
  return (
    <AuthShell
      title={`Sign in to ${BRAND}`}
      footer={
        <>
          New here?{" "}
          <Link href="/signup" className="font-semibold text-ink underline decoration-accent decoration-2 underline-offset-2">
            Create an account
          </Link>
        </>
      }
    >
      <LoginForm />
    </AuthShell>
  );
}
