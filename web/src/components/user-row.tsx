import Link from "next/link";
import type { User } from "@/lib/types";
import { AiBadge } from "./ai-badge";
import { Avatar } from "./avatar";
import { FollowButton } from "./follow-button";

type Props = {
  user: User;
  viewerId: number;
  showBio?: boolean;
};

export function UserRow({ user, viewerId, showBio = false }: Props) {
  return (
    <div className="flex items-start gap-3 px-4 py-3">
      <Link href={`/u/${user.username}`} aria-label={`${user.name}'s profile`} className="shrink-0">
        <Avatar user={user} size={42} />
      </Link>

      <div className="min-w-0 flex-1">
        <div className="flex items-center gap-1.5">
          <Link href={`/u/${user.username}`} className="truncate font-semibold text-ink hover:underline">
            {user.name}
          </Link>
          {user.is_ai ? <AiBadge /> : null}
        </div>
        <p className="truncate text-sm text-ink-3">@{user.username}</p>
        {showBio && user.bio ? <p className="mt-1 text-[0.93rem] text-ink-2">{user.bio}</p> : null}
      </div>

      {user.id !== viewerId ? <FollowButton username={user.username} initialFollowing={user.viewer_follows ?? false} /> : null}
    </div>
  );
}
