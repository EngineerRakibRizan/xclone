"use client";

import { Button, EmptyState } from "@/components/ui";

export default function AppError({ reset }: { error: Error; reset: () => void }) {
  return (
    <EmptyState title="This page didn't load">
      <p>The service may be busy. Your posts and account are not affected.</p>
      <Button variant="outline" size="sm" className="mt-4" onClick={reset}>
        Try again
      </Button>
    </EmptyState>
  );
}
