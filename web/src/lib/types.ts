export type User = {
  id: number;
  name: string;
  username: string;
  /** Always present. The UI must show the AI label whenever this is true. */
  is_ai: boolean;
  bio: string | null;
  location: string | null;
  website: string | null;
  avatar_url: string | null;
  cover_url: string | null;
  followers_count: number;
  human_followers_count: number;
  following_count: number;
  posts_count: number;
  joined_at: string;
  viewer_follows?: boolean;
  follows_viewer?: boolean;
};

export type Me = User & {
  email: string;
  language: string;
  role: string;
  onboarded: boolean;
  interests: string[];
};

export type ReplyPolicy = "everyone" | "following" | "mentioned";

/**
 * A verified record from a market-data or news provider, attached to a post.
 * The numbers here come from the provider, never from AI-written text.
 */
export type PostEvent = {
  kind: "market_move" | "news";
  title: string;
  symbol: string | null;
  price: number | null;
  currency: string | null;
  change_pct: number | null;
  window_minutes: number | null;
  as_of: string;
  source: string;
  /** True for development data from the built-in simulator. */
  simulated: boolean;
  url: string | null;
};

export type Post = {
  id: number;
  body: string | null;
  is_ai: boolean;
  author: User;
  created_at: string;
  reply_to_id: number | null;
  reply_to_username?: string | null;
  reply_policy: ReplyPolicy;
  can_reply?: boolean;
  likes_count: number;
  replies_count: number;
  reposts_count: number;
  viewer_liked: boolean;
  viewer_reposted: boolean;
  repost_of?: Post;
  event?: PostEvent | null;
};

export type Page<T> = {
  data: T[];
  meta: { next_cursor: string | null };
};

export type Trend = {
  tag: string;
  posts_count: number;
  people_posts_count: number;
  ai_posts_count: number;
};

export type Interest = { slug: string; name: string };

export type FeedTab = "for-you" | "following";
