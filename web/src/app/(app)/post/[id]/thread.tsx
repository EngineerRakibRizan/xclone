"use client";

import { useRouter } from "next/navigation";
import { useRef } from "react";
import type { Me, Page, Post } from "@/lib/types";
import { Composer } from "@/components/composer";
import { PostCard } from "@/components/post-card";
import { PostList, type PostListHandle } from "@/components/post-list";
import { EmptyState } from "@/components/ui";

type Props = {
  me: Me;
  post: Post;
  ancestors: Post[];
  initialReplies: Page<Post>;
};

export function Thread({ me, post, ancestors, initialReplies }: Props) {
  const router = useRouter();
  const list = useRef<PostListHandle>(null);

  // Opening a repost row shows the original post.
  const subject = post.repost_of ?? post;

  return (
    <>
      {ancestors.map((ancestor) => (
        <PostCard key={ancestor.id} post={ancestor} viewer={me} connected />
      ))}

      <PostCard post={subject} viewer={me} focused onDeleted={() => router.push("/home")} />

      {subject.can_reply === false ? (
        <p className="border-b border-line px-4 py-3 text-sm text-ink-2">
          {subject.reply_policy === "following"
            ? `Only accounts @${subject.author.username} follows can reply.`
            : `Only accounts @${subject.author.username} mentioned can reply.`}
        </p>
      ) : (
        <Composer
          me={me}
          replyTo={{ id: subject.id, username: subject.author.username }}
          onPosted={(reply) => list.current?.add(reply, "bottom")}
        />
      )}

      <PostList
        ref={list}
        endpoint={`/posts/${subject.id}/replies`}
        initial={post.repost_of ? null : initialReplies}
        viewer={me}
        empty={subject.can_reply === false ? null : <EmptyState title="No replies yet">Start the conversation above.</EmptyState>}
      />
    </>
  );
}
