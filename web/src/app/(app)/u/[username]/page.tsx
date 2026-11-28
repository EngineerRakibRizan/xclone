import { notFound } from "next/navigation";
import { Suspense } from "react";
import { api, ApiError, getMe } from "@/lib/api";
import type { Page, Post, User } from "@/lib/types";
import { ProfileSkeleton } from "@/components/skeletons";
import { ProfileView } from "./profile-view";

export default function ProfilePage(props: PageProps<"/u/[username]">) {
  return (
    <Suspense fallback={<ProfileSkeleton />}>
      <Profile params={props.params} />
    </Suspense>
  );
}

async function Profile({ params }: { params: Promise<{ username: string }> }) {
  const { username } = await params;

  if (!/^[A-Za-z0-9_]{3,20}$/.test(username)) {
    notFound();
  }

  const [me, { data: user }, posts] = await Promise.all([
    getMe(),
    api<{ data: User }>(`/users/${username}`),
    api<Page<Post>>(`/users/${username}/posts`),
  ]).catch((error: unknown) => {
    if (error instanceof ApiError && error.status === 404) {
      notFound();
    }
    throw error;
  });

  return (
    <>
      <title>{`${user.name} (@${user.username})`}</title>
      <ProfileView user={user} me={me} initialPosts={posts} />
    </>
  );
}
