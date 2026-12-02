import type { Metadata } from "next";
import Link from "next/link";
import { AuthShell } from "@/components/auth-shell";
import { linkClass } from "@/components/ui";
import { ForgotForm } from "./forgot-form";

export const metadata: Metadata = { title: "Reset your password" };

export default function ForgotPasswordPage() {
  return (
    <AuthShell title="Reset your password" lead="Enter the email address of your account and we will send you a link." footer={
        <>
          Remembered it?{" "}
          <Link href="/login" className={linkClass}>
            Sign in
          </Link>
        </>
      }>
      <ForgotForm />
    </AuthShell>
  );
}
