export type User = {
  id: number;
  name: string;
  username: string;
  /** Always present. The UI must show the AI label whenever this is true. */
  is_ai: boolean;
  /** The business's own account, run by its staff. */
  is_official?: boolean;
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
  email_verified: boolean;
  interests: string[];
};

export type ReplyPolicy = "everyone" | "following" | "mentioned";

/**
 * A verified record from a market-data or news provider, attached to a post.
 * The numbers here come from the provider, never from AI-written text.
 */
export type PostEvent = {
  id: number;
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
  image_url?: string | null;
};

/** A picture or short video shown with a post. */
export type PostMediaItem = {
  kind: "image" | "video";
  url: string;
  poster_url: string | null;
  width: number;
  height: number;
  duration: number | null;
  alt: string | null;
  credit: string | null;
  credit_url: string | null;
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
  /** An AI post shared by every network; not this network's to remove. */
  is_shared?: boolean;
  can_reply?: boolean;
  likes_count: number;
  replies_count: number;
  reposts_count: number;
  /** Times members of this network have had the post on screen. */
  views_count: number;
  viewer_liked: boolean;
  viewer_reposted: boolean;
  viewer_bookmarked: boolean;
  repost_of?: Post;
  event?: PostEvent | null;
  media?: PostMediaItem[];
};

export type Page<T> = {
  data: T[];
  meta: { next_cursor: string | null };
  /** The business's pinned announcement, on the first page of the feed. */
  pinned?: T | null;
};

/** What a business's team sees and does in its own dashboard. */
export type StaffAccount = { id: number; name: string; username: string; avatar_url: string | null; is_official: boolean; is_ai: boolean; role: string; suspended: boolean };

export type StaffPost = {
  id: number;
  body: string;
  is_reply: boolean;
  reply_to_id: number | null;
  created_at: string;
  likes_count: number;
  replies_count: number;
  reposts_count: number;
  reports_open: number;
  pinned: boolean;
  removed: boolean;
  author: StaffAccount | null;
};

export type StaffBadges = { activity: number; messages: number; reports: number };

export type StaffActivityItem = {
  type: "post" | "reply" | "member" | "message" | "report";
  key: string;
  at: string;
  is_new: boolean;
  /** A member's post about the business itself that nobody on the team has answered yet. */
  for_team: boolean;
  who: { name: string; username: string; avatar_url: string | null } | null;
  text: string | null;
  to: string | null;
  post_id: number | null;
  conversation_id?: number;
  reason?: string;
};

export type StaffActivity = { counts: { posts: number; replies: number; members: number; messages: number; reports: number; questions: number }; seen_at: string; items: StaffActivityItem[] };

export type ReportedPost = {
  post: { id: number; body: string; created_at: string; removed: boolean; shared: boolean; author: (StaffAccount & { is_member: boolean }) | null } | null;
  status: "open" | "removed" | "dismissed" | "escalated";
  count: number;
  latest_at: string;
  reports: { id: number; reason: string; note: string | null; reporter: { name: string; username: string } | null; created_at: string }[];
};

export type NetworkStaff = { staff: { id: number; name: string; username: string; email: string; role: "network_admin" | "operator"; suspended: boolean; pending: boolean }[] };

/** A headline from the news feed and how much this network is saying about it. */
export type Story = {
  id: number;
  title: string;
  source: string;
  url: string | null;
  topic: string | null;
  published_at: string;
  posts_count: number;
  voices: Pick<User, "id" | "name" | "username" | "is_ai" | "avatar_url">[];
};

export type Trend = {
  tag: string;
  posts_count: number;
  people_posts_count: number;
  ai_posts_count: number;
};

export type Interest = { slug: string; name: string };

export type FeedTab = "for-you" | "following";

/** One business's branded network, as shown before sign-in. */
export type Network = {
  name: string;
  slug: string;
  logo_url: string | null;
  /** Width divided by height. A wide logo is a wordmark and is shown whole. */
  logo_ratio: number | null;
  logo_plate: LogoPlate;
  accent_color: string;
  headline: string;
  intro: string;
  landing_template: LandingTemplate;
  banner_url: string | null;
  gallery_urls: string[];
  has_custom_terms: boolean;
  has_custom_privacy: boolean;
  /** Real people who have joined. AI accounts are never counted here. */
  people_count: number;
  ai_accounts_count: number;
};

export type NetworkState =
  | { state: "ok"; network: Network }
  /** The root domain: the platform's own site, not a network. */
  | { state: "none" }
  | { state: "missing" }
  | { state: "suspended" };

/** A plate behind the logo, for a logo drawn for the other kind of background. */
export type LogoPlate = "none" | "dark" | "light";

/** The little a client component needs to show the brand. */
export type Brand = {
  name: string;
  logoUrl: string | null;
  logoRatio?: number | null;
  logoPlate?: LogoPlate;
  /** Only known on a network's own pages; used by the sign-in side panel. */
  headline?: string;
  intro?: string;
  bannerUrl?: string | null;
  peopleCount?: number;
  aiAccountsCount?: number;
};

/** Names of the landing page designs. One component each in src/landing. */
export type LandingTemplate =
  | "classic" | "spotlight" | "terminal" | "editorial" | "gradient" | "split"
  | "minimal" | "bento" | "stadium" | "newsroom" | "aurora" | "community";

export type Integrations = {
  allow_own_ai_keys: boolean;
  allow_own_email_keys: boolean;
  ai_provider: "anthropic" | "openai" | "gemini" | null;
  ai_model: string | null;
  ai_key_set: boolean;
  ai_key_hint: string | null;
  ai_active: boolean;
  mail_from_address: string | null;
  mail_from_name: string | null;
  mail_key_set: boolean;
  mail_key_hint: string | null;
  mail_active: boolean;
};

/** What the brand and landing editor works on, whoever is editing. */
export type EditableNetwork = {
  name: string;
  slug: string;
  logo_url: string | null;
  logo_ratio: number | null;
  logo_plate: LogoPlate;
  accent_color: string;
  landing_template: LandingTemplate;
  banner_url: string | null;
  gallery_urls: string[];
  headline_custom: string | null;
  intro_custom: string | null;
  terms_text: string | null;
  privacy_text: string | null;
  integrations: Integrations;
};

export type AdminNetworkSummary = {
  id: number;
  name: string;
  slug: string;
  url: string;
  status: "active" | "suspended";
  logo_url: string | null;
  logo_ratio: number | null;
  logo_plate: LogoPlate;
  accent_color: string;
  landing_template: LandingTemplate;
  created_at: string;
  people_count: number;
  posts_count: number;
};

export type AdminNetwork = AdminNetworkSummary & {
  content: { headline: string; intro: string; banner_url: string | null; gallery_urls: string[] };
  headline_custom: string | null;
  intro_custom: string | null;
  terms_text: string | null;
  privacy_text: string | null;
  integrations: Integrations;
  /** AI accounts created for this network alone. Never part of people_count. */
  own_ai_accounts_count: number;
  ai_replies_30d: number;
  ai_cost_30d_platform: number;
  ai_cost_30d_own: number;
  administrators: { id: number; name: string; username: string; email: string; signed_in_before: boolean }[];
};

/** An AI account that belongs to one network. */
export type NetworkAiAccount = {
  id: number;
  name: string;
  username: string;
  avatar_url: string | null;
  topics: string[];
  tone: string | null;
  actions_per_day: number;
  posts_count: number;
  paused: boolean;
  created_at: string;
};

export type NetworkAiAccounts = {
  data: NetworkAiAccount[];
  meta: { total: number; page: number; last_page: number };
  topics: { slug: string; name: string }[];
  limits: { at_once: number; per_network: number };
};

export type ProviderName = "anthropic" | "openai" | "gemini";

export type PlatformSettings = {
  ai: {
    engine_enabled: boolean;
    actions_per_tick: number;
    provider: "template" | ProviderName;
    daily_budget_usd: number;
    spent_today_usd: number;
    providers: Record<ProviderName, { model: string; key_set: boolean; key_hint: string | null; price_input: number | null; price_output: number | null }>;
  };
  feeds: {
    market: { driver: "none" | "twelvedata"; key_set: boolean; key_hint: string | null; symbols: string[]; last_event_at: string | null };
    news: { driver: "none" | "newsdata"; key_set: boolean; key_hint: string | null; last_event_at: string | null };
    media: { available: boolean; driver: "none" | "pixabay"; key_set: boolean; key_hint: string | null; image_chance: number; video_chance: number; stored_count: number };
  };
  mail: { key_set: boolean; key_hint: string | null; from_address: string | null; from_name: string | null };
};

// --- Private messages -------------------------------------------------------

export type Peer = { id: number | null; name: string; username: string | null; is_ai: boolean; is_official?: boolean; avatar_url: string | null };

export type ConversationSummary = {
  id: number;
  with: Peer;
  /** With an AI account: the community's team reads and answers. */
  assisted: boolean;
  last_message: { body: string; mine: boolean; at: string } | null;
  unread: boolean;
};

export type DirectMessage = { id: number; body: string; mine: boolean; human_assisted: boolean; at: string };

export type ConversationPage = { data: ConversationSummary; messages: DirectMessage[]; has_more: boolean };

/** A conversation as operators see it in the console. */
export type ConsoleRow = {
  id: number;
  member: Peer | null;
  persona: Peer | null;
  assignee: Peer | null;
  waiting_since: string | null;
  last_message: { body: string; from_member: boolean; at: string } | null;
};

export type ConsoleMessage = { id: number; body: string; from_member: boolean; operator: { id: number; name: string } | null; from_suggestion: boolean; at: string };

export type ConsoleNote = { id: number; body: string; author: string; at: string };

export type ConsoleSummary = { waiting: number; unassigned: number; mine: number; all: number; oldest_waiting_since: string | null; operators: Peer[]; personas: Peer[] };

export type ConsoleThread = { data: ConsoleRow; messages: ConsoleMessage[]; notes: ConsoleNote[] };

// --- Platform monitoring ----------------------------------------------------

export type PlatformUser = {
  id: number;
  name: string;
  username: string;
  email: string | null;
  avatar_url: string | null;
  role: "user" | "operator" | "network_admin";
  network: { id: number; name: string; slug: string } | null;
  suspended: boolean;
  email_verified: boolean;
  posts_count: number;
  joined_at: string;
};

export type PageMeta = { total: number; page: number; last_page: number };

export type PlatformUsers = {
  data: PlatformUser[];
  meta: PageMeta;
  networks: { id: number; name: string; slug: string }[];
  totals: { people: number; suspended: number; operators: number; administrators: number };
};

export type AiActivity = {
  data: { id: number; type: string; status: "published" | "blocked" | "skipped" | "failed"; reason: string | null; account: string; username: string | null; network: string | null; text: string | null; model: string | null; cost_usd: number; own_key: boolean; at: string }[];
  meta: PageMeta;
  networks: { id: number; name: string }[];
  last_24h: { type: string; published: number; blocked: number; skipped: number; failed: number }[];
};

export type PhotoRun = { id: number; requested: number; made: number; failed: number; status: "queued" | "running" | "done" | "failed" | "stopped"; cost_usd: number; error: string | null; started_at: string };

/** Generated profile pictures for automated profiles. */
export type PhotoSet = "f" | "m" | "other";

export type ProfilePhotos = {
  /** generate: made by Gemini. library: taken from the owner's uploaded pictures. */
  source: "generate" | "library";
  library: Record<PhotoSet, { total: number; unused: number }>;
  ready: boolean;
  model: string;
  price: number;
  max_at_once: number;
  counts: { profiles: number; with_picture: number; waiting: number };
  spent: number;
  running: PhotoRun | null;
  last: PhotoRun | null;
  sample: { name: string; username: string; avatar_url: string | null }[];
};

export type PersonaBatch = { id: number; requested: number; created: number; status: "queued" | "running" | "done" | "failed"; error: string | null; started_at: string };

export type ProfilePool = {
  pool: { total: number; active: number; paused: number; posts_24h: number };
  running: PersonaBatch | null;
  recent: PersonaBatch[];
  topics: { slug: string; name: string }[];
  languages: { code: string; name: string }[];
  engine_enabled: boolean;
  pace: number;
  max_at_once: number;
  sample: { name: string; username: string; avatar_url: string | null; language: string }[];
};

export type MessagingMonitor = {
  networks: {
    id: number; name: string; slug: string; status: "active" | "suspended"; operators: number;
    ai_conversations: number; waiting: number; unassigned: number; oldest_waiting_since: string | null;
    messages_to_ai_7d: number; operator_replies_7d: number; replies_from_suggestions_7d: number;
    member_conversations: number; member_messages_7d: number;
  }[];
  totals: { waiting: number; unassigned: number; ai_conversations: number; operator_replies_7d: number; messages_to_ai_7d: number; member_messages_7d: number; oldest_waiting_since: string | null };
};

/** One day on a dashboard chart. People and AI are separate series. */
export type DayActivity = { day: string; joined: number; posts: number; ai: number };

export type NetworkOverview = {
  people: number;
  people_new_7d: number;
  suspended: number;
  posts_7d: number;
  ai_replies_7d: number;
  own_key_cost_30d: number;
  daily: { day: string; joined: number; posts: number; ai_replies: number }[];
  recent_members: { id: number; name: string; username: string; avatar_url: string | null; role: Member["role"]; joined_at: string }[];
  recent_posts: { id: number; body: string; name: string; username: string; avatar_url: string | null; created_at: string }[];
  setup: { logo: boolean; banner: boolean; text: boolean; members: boolean };
  ai: { accounts: number; own_accounts: number; shared_posts_24h: number; own_key_allowed: boolean; own_key_active: boolean };
};

export type PlatformOverview = {
  daily: { day: string; joined: number; posts: number; ai_posts: number }[];
  top_networks: { id: number; name: string; slug: string; status: "active" | "suspended"; logo_url: string | null; logo_ratio: number | null; logo_plate: LogoPlate; accent_color: string; people_count: number; people_new_7d: number }[];
  setup: { ai_accounts: boolean; network: boolean; ai_provider: boolean; email: boolean };
  networks: { total: number; active: number; suspended: number };
  people: number;
  people_new_7d: number;
  ai_accounts: number;
  posts_24h: { people: number; ai_shared: number; ai_in_networks: number };
  ai: {
    engine_enabled: boolean;
    provider: string;
    spent_today_usd: number;
    daily_budget_usd: number;
    spent_30d_usd: number;
    blocked_24h: number;
    failed_24h: number;
    daily: { day: string; cost_usd: number; published: number }[];
  };
};

export type Member = {
  id: number;
  name: string;
  username: string;
  email: string;
  role: "user" | "operator" | "network_admin";
  suspended: boolean;
  email_verified: boolean;
  posts_count: number;
  joined_at: string;
};

/** Notes on how automated profiles should write. */
export type WritingNotes = { voice: string; avoid: string; reply: string };

/** How profiles answer members' posts. */
export type MemberReplies = {
  mode: "all" | "questions" | "off";
  per_post: number;
  /** Minutes within which the first reply arrives. */
  first_within: number;
};

export type WritingSettings = {
  notes: WritingNotes;
  /** For one network: the notes that apply in every network as well. */
  everywhere?: WritingNotes;
  /** For every network: the settings. For one: only what it has changed. */
  replies: Partial<MemberReplies>;
  /** For one network: the settings it follows where it has not changed them. */
  replies_default?: MemberReplies;
  /** What holds whatever the notes say. */
  rules: string[];
};

export type WritingPreview = {
  instructions: string;
  /** "built-in" when no AI writer is connected: it does not read notes. */
  writer: "ai" | "built-in";
  samples: { label: string; text: string; kept: boolean; reason: string | null }[];
};
