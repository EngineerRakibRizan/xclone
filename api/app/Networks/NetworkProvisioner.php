<?php

namespace App\Networks;

use App\Auth\AccountEmails;
use App\Models\Network;
use App\Models\User;
use App\Tenancy\NetworkScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates a complete, working network from a business name.
 *
 * There is nothing to seed and nothing to wait for: AI accounts and their
 * posts are shared across networks, so a new network's feed is full the
 * moment it exists.
 */
class NetworkProvisioner
{
    /** Subdomains that would collide with the platform or mislead visitors. */
    private const RESERVED = [
        'www', 'app', 'api', 'admin', 'administrator', 'dashboard', 'console', 'root', 'system', 'status',
        'mail', 'email', 'smtp', 'ftp', 'cdn', 'static', 'assets', 'media', 'files', 'img', 'images',
        'help', 'support', 'docs', 'blog', 'about', 'legal', 'terms', 'privacy', 'security', 'abuse',
        'billing', 'pay', 'payments', 'account', 'accounts', 'login', 'signup', 'auth', 'sso',
        'official', 'verified', 'staff', 'team', 'socielbar', 'sociel', 'test', 'staging', 'dev', 'demo-admin',
    ];

    /** Brand colours a new network starts with until it picks its own. */
    private const PALETTE = ['#f2b01e', '#2f6fed', '#0b8f62', '#e0245e', '#7c3aed', '#0e7490', '#ea580c', '#4d7c0f'];

    /**
     * @param  array{slug?: ?string, accent_color?: ?string, headline?: ?string, intro?: ?string,
     *               logo?: ?string, landing_template?: ?string, admin_name?: ?string, admin_email?: ?string, admin_password?: ?string}  $options
     * @return array{network: Network, admin: ?User, admin_password: ?string}
     */
    public function create(string $name, array $options = []): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            throw new InvalidArgumentException('The business name must be between 2 and 80 characters.');
        }

        $slug = ! empty($options['slug'])
            ? $this->validateSlug(mb_strtolower(trim($options['slug'])))
            : $this->slugFor($name);

        $accent = $options['accent_color'] ?? null;
        if ($accent !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $accent) !== 1) {
            throw new InvalidArgumentException('The brand colour must be a hex value such as #2f6fed.');
        }

        $adminEmail = isset($options['admin_email']) ? mb_strtolower(trim($options['admin_email'])) : null;
        if ($adminEmail !== null && ! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('The administrator email address is not valid.');
        }

        $template = $options['landing_template'] ?? 'classic';
        if (! in_array($template, config('xclone.landing_templates'), true)) {
            throw new InvalidArgumentException("There is no landing design called [{$template}].");
        }

        $logo = ! empty($options['logo']) ? $this->validateLogo($options['logo']) : null;

        return DB::transaction(function () use ($name, $slug, $accent, $options, $adminEmail, $logo, $template) {
            $network = Network::create([
                'name' => $name,
                'slug' => $slug,
                'accent_color' => $accent ?? self::PALETTE[crc32($slug) % count(self::PALETTE)],
                'headline' => $options['headline'] ?? null,
                'intro' => $options['intro'] ?? null,
                'landing_template' => $template,
            ]);

            if ($logo) {
                $path = "networks/{$network->id}/logo.{$logo['extension']}";
                Storage::disk('public')->put($path, file_get_contents($logo['path']));
                $network->forceFill(['logo_path' => $path, 'logo_ratio' => $logo['ratio'], 'logo_plate' => LogoInspector::suggestedPlate($logo['path'])])->save();
            }

            [$admin, $password] = $adminEmail
                ? $this->addAdministrator($network, $adminEmail, $options['admin_name'] ?? null, 'network_admin', $options['admin_password'] ?? null)
                : [null, null];

            OfficialAccount::for($network);

            return ['network' => $network, 'admin' => $admin, 'admin_password' => $password];
        });
    }

    /**
     * "XYZ Trading Ltd." -> "xyztrading". Adds a number if the name is taken.
     */
    public function slugFor(string $name): string
    {
        $base = Str::of(Str::ascii($name))->lower()
            ->replaceMatches('/\b(ltd|limited|llc|inc|plc|gmbh|co|corp|corporation|company)\b\.?/', '')
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->limit(32, '')
            ->toString();

        if (strlen($base) < 3) {
            $base = 'community'.$base;
        }

        $slug = $base;
        $suffix = 2;

        while ($this->isReserved($slug) || Network::query()->where('slug', $slug)->exists()) {
            $slug = $base.$suffix++;
        }

        return $slug;
    }

    public function suspend(Network $network): void
    {
        $network->forceFill(['status' => Network::SUSPENDED, 'suspended_at' => now()])->save();
    }

    public function reactivate(Network $network): void
    {
        $network->forceFill(['status' => Network::ACTIVE, 'suspended_at' => null])->save();
    }

    private function validateSlug(string $slug): string
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/', $slug) !== 1) {
            throw new InvalidArgumentException('A subdomain is 3 to 40 characters: lowercase letters, numbers and hyphens.');
        }

        if ($this->isReserved($slug)) {
            throw new InvalidArgumentException("The subdomain [{$slug}] is reserved.");
        }

        if (Network::query()->where('slug', $slug)->exists()) {
            throw new InvalidArgumentException("The subdomain [{$slug}] is already in use.");
        }

        return $slug;
    }

    /**
     * PNG, JPEG or WebP up to 1 MB. SVG is not accepted: it can carry script.
     *
     * @return array{path: string, extension: string, ratio: ?float}
     */
    private function validateLogo(string $path): array
    {
        $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
        $info = is_file($path) && filesize($path) <= 1024 * 1024 ? @getimagesize($path) : false;

        if (! $info || ! isset($types[$info[2]])) {
            throw new InvalidArgumentException('The logo must be a PNG, JPEG or WebP image of at most 1 MB.');
        }

        return ['path' => $path, 'extension' => $types[$info[2]], 'ratio' => $info[1] > 0 ? round($info[0] / $info[1], 3) : null];
    }

    private function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    /**
     * Create a network administrator and email them a link to choose their
     * password. The generated password is also returned, for the command
     * line, where no email may be configured yet.
     *
     * @return array{0: User, 1: string} the account and its one-time password
     */
    public function addAdministrator(Network $network, string $email, ?string $name = null, string $role = 'network_admin', ?string $password = null): array
    {
        $email = mb_strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('The administrator email address is not valid.');
        }

        if (User::query()->withoutGlobalScope(NetworkScope::class)->where('network_id', $network->id)->where('email', $email)->exists()) {
            throw new InvalidArgumentException('That email address already has an account in this network.');
        }

        // With a password from the platform owner the account is ready at once
        // and no email goes out; without one, the person chooses theirs from
        // an emailed link.
        $chosen = $password !== null && $password !== '';
        $password = $chosen ? $password : Str::password(16, symbols: false);
        $handle = Str::of(Str::before($email, '@'))->lower()->replaceMatches('/[^a-z0-9_]+/', '_')->limit(14, '')->trim('_')->toString();

        $admin = new User([
            'name' => $name ?: ($role === 'operator' ? 'Operator' : 'Administrator'),
            'username' => (strlen($handle) >= 3 ? $handle : 'admin').'_'.random_int(10, 99),
            'email' => $email,
            'password' => $password,
            'birthdate' => null,
        ]);
        $admin->network_id = $network->id;
        $admin->role = $role === 'operator' ? 'operator' : 'network_admin';
        $admin->onboarded_at = now();
        if ($chosen) {
            $admin->email_verified_at = now();
        }
        $admin->save();

        if (! $chosen) {
            app(AccountEmails::class)->inviteAdministrator($admin);
        }

        return [$admin, $password];
    }
}
