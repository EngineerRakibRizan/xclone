<?php

namespace App\Http\Controllers\Api\Admin;

use App\Ai\Persona\PersonaFactory;
use App\Http\Controllers\Controller;
use App\Models\Interest;
use App\Models\Network;
use App\Models\User;
use App\Networks\NetworkEditor;
use App\Networks\NetworkPersonas;
use App\Networks\NetworkProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class NetworkController extends Controller
{
    public function __construct(private NetworkProvisioner $provisioner, private NetworkEditor $editor) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q'));

        $networks = Network::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('slug', 'ilike', '%'.addcslashes($search, '%_\\').'%')))
            ->orderByDesc('id')
            ->paginate(50);

        $ids = $networks->pluck('id');
        $people = DB::table('users')->where('is_ai', false)->where('is_official', false)->where('is_hidden', false)->whereIn('network_id', $ids)->groupBy('network_id')
            ->selectRaw('network_id, count(*) as total')->pluck('total', 'network_id');
        $posts = DB::table('posts')->whereIn('network_id', $ids)->whereNull('deleted_at')->groupBy('network_id')
            ->selectRaw('network_id, count(*) as total')->pluck('total', 'network_id');

        return response()->json([
            'data' => $networks->getCollection()->map(fn (Network $network) => [
                ...$this->summary($network),
                'people_count' => (int) ($people[$network->id] ?? 0),
                'posts_count' => (int) ($posts[$network->id] ?? 0),
            ]),
            'meta' => ['total' => $networks->total(), 'page' => $networks->currentPage(), 'last_page' => $networks->lastPage()],
        ]);
    }

    /** Name in, working network out. Everything else is optional. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'slug' => ['nullable', 'string', 'max:40'],
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'headline' => ['nullable', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:600'],
            'landing_template' => ['nullable', Rule::in(config('xclone.landing_templates'))],
            'admin_email' => ['nullable', 'email', 'max:255'],
            'admin_name' => ['nullable', 'string', 'max:50'],
            // Given: the administrator signs in with it straight away. Left out: they are emailed a link.
            'admin_password' => ['nullable', 'string', Password::min(8), 'max:200'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            // Start with copies of another network's automated profiles and their posts.
            'copy_from' => ['nullable', 'integer', Rule::exists('networks', 'id')],
        ]);

        try {
            $result = $this->provisioner->create($data['name'], [
                ...$data,
                'logo' => $request->file('logo')?->getPathname(),
            ]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        $copied = empty($data['copy_from']) ? null
            : app(\App\Networks\NetworkTransfer::class)->copy(Network::query()->findOrFail($data['copy_from']), $result['network']);

        return response()->json([
            'data' => $this->detail($result['network']),
            'admin_invited' => $result['admin'] !== null && empty($data['admin_password']),
            'admin_ready' => $result['admin'] !== null && ! empty($data['admin_password']),
            'copied' => $copied,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->detail(Network::query()->findOrFail($id))]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        $data = $request->validate([
            ...NetworkEditor::contentRules(),
            ...NetworkEditor::integrationRules(),
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'allow_own_ai_keys' => ['sometimes', 'boolean'],
            'allow_own_email_keys' => ['sometimes', 'boolean'],
        ]);

        // Permissions first, so keys sent in the same request are accepted.
        $network->forceFill(array_intersect_key($data, array_flip(['name', 'allow_own_ai_keys', 'allow_own_email_keys'])))->save();

        $this->editor->updateContent($network, array_intersect_key($data, NetworkEditor::contentRules()));

        try {
            $this->editor->updateIntegrations($network, array_intersect_key($data, NetworkEditor::integrationRules()));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['ai_key' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->detail($network->fresh())]);
    }

    public function suspend(int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $this->provisioner->suspend($network);

        return response()->json(['data' => $this->detail($network->fresh())]);
    }

    public function reactivate(int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $this->provisioner->reactivate($network);

        return response()->json(['data' => $this->detail($network->fresh())]);
    }

    public function storeImage(Request $request, int $id, string $kind): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $request->validate(NetworkEditor::imageRules($kind));

        try {
            $this->editor->storeImage($network, $kind, $request->file('image'));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->detail($network->fresh())]);
    }

    public function removeImage(Request $request, int $id, string $kind): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $this->editor->removeImage($network, $kind, $request->has('index') ? (int) $request->query('index') : null);

        return response()->json(['data' => $this->detail($network->fresh())]);
    }

    public function addAdministrator(Request $request, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $this->provisioner->addAdministrator($network, $data['email'], $data['name'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->detail($network->fresh())], 201);
    }

    /** The network's own AI accounts, newest first, and the topics they can be given. */
    public function aiAccounts(Request $request, NetworkPersonas $personas, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $accounts = $personas->query($network)->with('interests:id,name,slug')->orderByDesc('id')->paginate(25);

        return response()->json([
            'data' => $accounts->getCollection()->map(fn (User $account) => $this->aiAccount($account)),
            'meta' => ['total' => $accounts->total(), 'page' => $accounts->currentPage(), 'last_page' => $accounts->lastPage()],
            'topics' => Interest::query()->orderBy('position')->get(['slug', 'name']),
            'limits' => ['at_once' => NetworkPersonas::MAX_AT_ONCE, 'per_network' => NetworkPersonas::MAX_PER_NETWORK],
        ]);
    }

    /**
     * Creates AI accounts that only this network will see: one per name
     * given, plus a number with generated names. They are AI accounts in
     * every respect, label included, and are never counted as members.
     */
    public function createAiAccounts(Request $request, NetworkPersonas $personas, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        // Blank lines in the pasted list are not names.
        $request->merge(['names' => array_values(array_filter((array) $request->input('names', []), fn ($name) => $name !== null && (! is_string($name) || trim($name) !== '')))]);

        $data = $request->validate([
            'names' => ['nullable', 'array', 'max:'.NetworkPersonas::MAX_AT_ONCE],
            'names.*' => ['string', 'min:2', 'max:50', 'not_regex:~[<>@#/\\\\]|https?:~i'],
            'count' => ['nullable', 'integer', 'min:0', 'max:'.NetworkPersonas::MAX_AT_ONCE],
            'name_style' => ['nullable', 'string', Rule::in(PersonaFactory::NAME_STYLES)],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['string', Rule::exists('interests', 'slug')],
        ], [
            'names.*.min' => 'Each name needs at least 2 characters.',
            'names.*.max' => 'Each name can have at most 50 characters.',
            'names.*.not_regex' => 'Names cannot contain links or the characters < > @ # / and backslash.',
        ]);

        try {
            $result = $personas->create($network, $data['names'] ?? [], (int) ($data['count'] ?? 0), $data['topics'] ?? [], $data['name_style'] ?? 'brand');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['names' => $e->getMessage()]);
        }

        return response()->json(['data' => [
            'created' => $result['created']->count(),
            'skipped' => $result['skipped'],
            'total' => $personas->query($network)->count(),
        ]], 201);
    }

    /** Pause stops an account acting; its posts stay. */
    public function pauseAiAccount(Request $request, NetworkPersonas $personas, int $id, int $account): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $paused = $request->validate(['paused' => ['required', 'boolean']])['paused'];

        $found = $personas->query($network)->findOrFail($account);
        $found->forceFill(['ai_paused' => $paused])->save();

        return response()->json(['data' => $this->aiAccount($found->load('interests:id,name,slug'))]);
    }

    public function deleteAiAccount(NetworkPersonas $personas, int $id, int $account): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $personas->delete($network, $personas->query($network)->findOrFail($account));

        return response()->json(['data' => ['total' => $personas->query($network)->count()]]);
    }

    /** The business's team: its administrators and operators. */
    public function staff(int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        return response()->json(['data' => $this->team($network)]);
    }

    /** Invites someone by email as an administrator or an operator of this network. */
    public function addStaff(Request $request, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:50'],
            'role' => ['required', Rule::in(['network_admin', 'operator'])],
            'password' => ['nullable', 'string', Password::min(8), 'max:200'],
        ]);

        try {
            $this->provisioner->addAdministrator($network, $data['email'], $data['name'] ?? null, $data['role'], $data['password'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->team($network)], 201);
    }

    /** Changes a member's role in this network: administrator, operator, or back to an ordinary member. */
    public function setStaffRole(Request $request, int $id, int $user): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $member = User::query()->people()->where('network_id', $network->id)->findOrFail($user);
        $data = $request->validate(['role' => ['required', Rule::in(['user', 'operator', 'network_admin'])]]);

        $member->role = $data['role'];
        $member->save();

        return response()->json(['data' => $this->team($network)]);
    }

    /**
     * Gives an administrator or operator a new password. They are signed out
     * everywhere, and an invitation that was never opened counts as accepted.
     */
    public function setStaffPassword(Request $request, int $id, int $user): JsonResponse
    {
        $network = Network::query()->findOrFail($id);
        $member = User::query()->people()->where('network_id', $network->id)
            ->whereIn('role', ['network_admin', 'operator'])->findOrFail($user);
        $data = $request->validate(['password' => ['required', 'string', Password::min(8), 'max:200']]);

        $member->forceFill(['password' => $data['password'], 'email_verified_at' => $member->email_verified_at ?? now()])->save();
        $member->tokens()->delete();
        DB::table('email_tokens')->where('user_id', $member->id)->delete();

        return response()->json(['data' => $this->team($network)]);
    }

    /**
     * A link that signs the platform owner in to this network's own
     * dashboard. It works once, for one minute.
     */
    public function enter(int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        return response()->json(['data' => ['url' => \App\Networks\PlatformAccess::link($network)]]);
    }

    /**
     * Deletes the network with everything in it: members, posts, messages,
     * its own automated profiles, its pictures and its address.
     */
    public function destroy(Request $request, \App\Networks\NetworkWiper $wiper, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        $request->validate(
            ['confirm' => ['required', 'string', 'in:'.$network->slug]],
            ['confirm.in' => "Type the network's address ({$network->slug}) to confirm."],
        );

        DB::transaction(function () use ($network, $wiper) {
            $network->delete();
            $wiper->recount();
        });

        // Its logo, banner, gallery and members' pictures.
        \Illuminate\Support\Facades\Storage::disk('public')->deleteDirectory('networks/'.$network->id);

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** @return array<string, mixed> */
    private function team(Network $network): array
    {
        return [
            'staff' => User::query()->people()->where('network_id', $network->id)->whereIn('role', ['network_admin', 'operator'])
                ->orderByRaw("case when role = 'network_admin' then 0 else 1 end")->orderBy('id')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->getAttributes()['email'],
                    'role' => $user->role,
                    'suspended' => $user->suspended_at !== null,
                    // Invited but has not chosen a password yet.
                    'pending' => $user->email_verified_at === null,
                ]),
        ];
    }

    /**
     * Moves this network's accounts and their posts to another network, or
     * gives the other network copies of its automated profiles and posts.
     */
    public function transfer(Request $request, \App\Networks\NetworkTransfer $transfer, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        $data = $request->validate([
            'to' => ['required', 'integer', Rule::exists('networks', 'id'), Rule::notIn([$network->id])],
            'mode' => ['required', Rule::in(['move', 'copy'])],
            'what' => ['required', Rule::in(\App\Networks\NetworkTransfer::WHAT)],
            // Moving takes accounts out of this network, so its address has to be typed.
            'confirm' => ['required_if:mode,move', 'nullable', 'string', 'in:'.$network->slug],
        ], [
            'to.not_in' => 'Choose a different network to transfer to.',
            'confirm.in' => "Type this network's address ({$network->slug}) to confirm.",
            'confirm.required_if' => "Type this network's address ({$network->slug}) to confirm.",
        ]);

        if ($data['mode'] === 'copy' && $data['what'] !== 'ai_accounts') {
            throw ValidationException::withMessages(['what' => "Members can be moved but not copied: a person's account exists once."]);
        }

        $target = Network::query()->findOrFail($data['to']);
        $result = $data['mode'] === 'copy' ? $transfer->copy($network, $target) : $transfer->move($network, $target, $data['what']);

        return response()->json(['data' => ['transferred' => $result, 'to' => ['id' => $target->id, 'name' => $target->name, 'slug' => $target->slug]]]);
    }

    /**
     * Deletes all posts, all automated profiles, all members, or all three,
     * from one network. The network's address has to be typed to confirm.
     */
    public function wipe(Request $request, \App\Networks\NetworkWiper $wiper, int $id): JsonResponse
    {
        $network = Network::query()->findOrFail($id);

        $data = $request->validate([
            'what' => ['required', \Illuminate\Validation\Rule::in(\App\Networks\NetworkWiper::NETWORK)],
            'confirm' => ['required', 'string', 'in:'.$network->slug],
        ], ['confirm.in' => "Type the network's address ({$network->slug}) to confirm."]);

        return response()->json(['data' => ['deleted' => $wiper->network($network, $data['what'])]]);
    }

    /** @return array<string, mixed> */
    private function aiAccount(User $account): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'username' => $account->username,
            'avatar_url' => $account->avatarUrl(),
            'topics' => $account->interests->pluck('name')->all(),
            'tone' => $account->ai_profile['tone'] ?? null,
            'actions_per_day' => (int) ($account->ai_profile['actions_per_day'] ?? 0),
            'posts_count' => (int) $account->posts_count,
            'paused' => (bool) $account->ai_paused,
            'created_at' => $account->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function summary(Network $network): array
    {
        return [
            'id' => $network->id,
            'name' => $network->name,
            'slug' => $network->slug,
            'url' => $network->url(),
            'status' => $network->status,
            'logo_url' => $network->logoUrl(),
            'logo_ratio' => $network->logo_ratio === null ? null : (float) $network->logo_ratio,
            'logo_plate' => $network->logo_plate ?? 'none',
            'accent_color' => $network->accent_color,
            'landing_template' => $network->landing_template,
            'created_at' => $network->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Network $network): array
    {
        $since = now()->subDays(30);
        $spend = DB::table('ai_actions')->where('network_id', $network->id)->where('created_at', '>=', $since);

        return [
            ...$this->summary($network),
            'content' => NetworkEditor::content($network),
            'headline_custom' => $network->headline,
            'intro_custom' => $network->intro,
            'terms_text' => $network->terms_text,
            'privacy_text' => $network->privacy_text,
            'integrations' => NetworkEditor::integrations($network),
            'people_count' => User::query()->people()->where('network_id', $network->id)->count(),
            'own_ai_accounts_count' => User::query()->where('is_ai', true)->where('network_id', $network->id)->count(),
            'posts_count' => DB::table('posts')->where('network_id', $network->id)->whereNull('deleted_at')->where('is_ai', false)->count(),
            'ai_replies_30d' => DB::table('posts')->where('network_id', $network->id)->where('is_ai', true)->where('created_at', '>=', $since)->count(),
            // What AI activity inside this network cost: on the platform's
            // keys, and on the network's own.
            'ai_cost_30d_platform' => round((float) (clone $spend)->where('own_key', false)->sum('cost_usd'), 4),
            'ai_cost_30d_own' => round((float) (clone $spend)->where('own_key', true)->sum('cost_usd'), 4),
            'administrators' => User::query()->people()->where('network_id', $network->id)->where('role', 'network_admin')->orderBy('id')
                ->get()->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->getAttributes()['email'],
                    'signed_in_before' => $user->email_verified_at !== null,
                ]),
        ];
    }
}
