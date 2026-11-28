"use client";

import { useState } from "react";
import { x } from "@/lib/client";
import { cx } from "@/lib/format";
import { buttonClass } from "./ui";

type Result = { following: boolean; followers_count: number; human_followers_count: number };

type Props = {
  username: string;
  initialFollowing: boolean;
  size?: "sm" | "md";
  onChange?: (result: Result) => void;
};

export function FollowButton({ username, initialFollowing, size = "sm", onChange }: Props) {
  const [following, setFollowing] = useState(initialFollowing);
  const [pending, setPending] = useState(false);

  async function toggle() {
    const next = !following;
    setFollowing(next); // Optimistic; rolled back below if the request fails.
    setPending(true);

    try {
      const result = await x<Result>(`/users/${username}/follow`, { method: next ? "POST" : "DELETE" });
      setFollowing(result.following);
      onChange?.(result);
    } catch {
      setFollowing(!next);
    } finally {
      setPending(false);
    }
  }

  return (
    <button
      type="button"
      onClick={toggle}
      disabled={pending}
      aria-pressed={following}
      aria-label={following ? `Unfollow @${username}` : `Follow @${username}`}
      className={cx(
        buttonClass(following ? "outline" : "primary", size),
        "group min-w-[6.5rem] shrink-0",
        following && "hover:border-danger hover:bg-danger-soft hover:text-danger",
      )}
    >
      {following ? (
        <>
          <span className="group-hover:hidden">Following</span>
          <span className="hidden group-hover:inline">Unfollow</span>
        </>
      ) : (
        "Follow"
      )}
    </button>
  );
}
