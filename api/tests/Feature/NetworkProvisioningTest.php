<?php

namespace Tests\Feature;

use App\Models\Network;
use App\Models\User;
use App\Networks\NetworkProvisioner;
use App\Social\PostPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NetworkProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_business_name_is_all_it_takes_to_get_a_working_network(): void
    {
        // AI content already on the platform before the network exists.
        app(PostPublisher::class)->publish(User::factory()->ai()->create(), 'Markets never sleep. #gold');

        $network = app(NetworkProvisioner::class)->create('XYZ Trading Ltd.')['network'];

        $this->assertSame('xyztrading', $network->slug);
        $this->assertSame(Network::ACTIVE, $network->status);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $network->accent_color);

        // The landing page has text without anyone writing any.
        $this->onNetwork($network)->getJson('/api/v1/network')
            ->assertOk()
            ->assertJsonPath('data.name', 'XYZ Trading Ltd.')
            ->assertJsonPath('data.headline', 'Welcome to XYZ Trading Ltd.')
            ->assertJsonPath('data.people_count', 0)
            ->assertJsonPath('data.ai_accounts_count', 1);

        // The first person to join finds the feed already populated.
        $token = $this->onNetwork($network)->postJson('/api/v1/auth/register', [
            'name' => 'First Member',
            'username' => 'first_member',
            'email' => 'first@example.com',
            'password' => 'correct-horse-9',
            'birthdate' => '1990-01-01',
        ])->assertCreated()->json('token');

        $this->onNetwork($network)->withToken($token)->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_ai', true);
    }

    public function test_subdomains_are_unique_and_never_reserved(): void
    {
        $provisioner = app(NetworkProvisioner::class);

        $this->assertSame('alphafx', $provisioner->create('Alpha FX')['network']->slug);
        $this->assertSame('alphafx2', $provisioner->create('Alpha-FX')['network']->slug);
        $this->assertSame('alphafx3', $provisioner->create('ALPHA FX LLC')['network']->slug);

        // Names that would produce a reserved or too-short subdomain.
        $this->assertSame('admin2', $provisioner->create('Admin')['network']->slug);
        $this->assertSame('communityab', $provisioner->create('AB')['network']->slug);
        // A name with no Latin letters still gets a usable subdomain.
        $this->assertMatchesRegularExpression('/^[a-z0-9]{3,40}$/', $provisioner->create('বাংলা নাম')['network']->slug);
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function badInput(): array
    {
        return [
            'empty name' => [' ', []],
            'reserved subdomain' => ['Fine Name', ['slug' => 'api']],
            'malformed subdomain' => ['Fine Name', ['slug' => 'Has Spaces']],
            'subdomain with dots' => ['Fine Name', ['slug' => 'a.b.c']],
            'taken subdomain' => ['Fine Name', ['slug' => 'testnet']],
            'bad colour' => ['Fine Name', ['accent_color' => 'red; background:url(x)']],
            'bad admin email' => ['Fine Name', ['admin_email' => 'not-an-email']],
        ];
    }

    /** @param array<string, string> $options */
    #[DataProvider('badInput')]
    public function test_bad_input_is_refused_and_creates_nothing(string $name, array $options): void
    {
        try {
            app(NetworkProvisioner::class)->create($name, $options);
            $this->fail('Expected the network to be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, Network::query()->count()); // only the test network
        }
    }

    public function test_a_network_administrator_can_be_created_with_the_network(): void
    {
        $result = app(NetworkProvisioner::class)->create('Acme Trading', [
            'admin_email' => 'Owner@Acme.example',
            'admin_name' => 'Acme Owner',
        ]);

        $admin = $result['admin'];
        $this->assertSame('network_admin', $admin->role);
        $this->assertSame($result['network']->id, $admin->network_id);
        $this->assertFalse($admin->is_ai);
        $this->assertGreaterThanOrEqual(16, strlen($result['admin_password']));

        // Signs in on their own network, and only there.
        $login = ['login' => 'owner@acme.example', 'password' => $result['admin_password']];
        $this->onNetwork($result['network'])->postJson('/api/v1/auth/login', $login)
            ->assertOk()->assertJsonPath('user.role', 'network_admin');
        $this->onNetwork($this->network)->postJson('/api/v1/auth/login', $login)->assertUnprocessable();
    }

    public function test_a_logo_is_stored_under_the_networks_own_folder(): void
    {
        Storage::fake('public');
        $logo = UploadedFile::fake()->image('logo.png', 200, 200);
        $notAnImage = UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml');

        $network = app(NetworkProvisioner::class)->create('Orbit Markets', ['logo' => $logo->getPathname()])['network'];

        Storage::disk('public')->assertExists("networks/{$network->id}/logo.png");
        $this->onNetwork($network)->getJson('/api/v1/network')
            ->assertJsonPath('data.logo_url', Storage::disk('public')->url("networks/{$network->id}/logo.png"));

        $this->expectException(InvalidArgumentException::class);
        app(NetworkProvisioner::class)->create('Bad Logo', ['logo' => $notAnImage->getPathname()]);
    }

    public function test_the_create_command_prints_the_address_and_the_one_time_password(): void
    {
        config(['xclone.root_domain' => 'socielbar.com']);

        $this->artisan('network:create', ['name' => 'Orbit Markets', '--admin-email' => 'owner@orbit.example'])
            ->expectsOutputToContain('orbitmarkets.socielbar.com')
            ->expectsOutputToContain('owner@orbit.example')
            ->assertSuccessful();

        $this->artisan('network:create', ['name' => 'Orbit Again', '--slug' => 'login'])->assertFailed();

        $this->assertSame(1, Network::query()->where('slug', 'orbitmarkets')->count());
    }

    public function test_a_suspended_network_is_closed_until_it_is_reactivated(): void
    {
        $network = app(NetworkProvisioner::class)->create('Orbit Markets')['network'];
        $member = User::factory()->in($network)->create();
        $token = $member->createToken('test')->plainTextToken;

        $this->artisan('network:manage', ['action' => 'suspend', 'slug' => 'orbitmarkets'])->assertSuccessful();

        $this->onNetwork($network)->getJson('/api/v1/network')->assertForbidden();
        $this->onNetwork($network)->withToken($token)->getJson('/api/v1/feed')->assertForbidden();
        $this->onNetwork($network)->postJson('/api/v1/auth/login', ['login' => 'x', 'password' => 'y'])->assertForbidden();

        $this->artisan('network:manage', ['action' => 'reactivate', 'slug' => 'orbitmarkets'])->assertSuccessful();

        $this->app['auth']->forgetGuards();
        $this->onNetwork($network)->withToken($token)->getJson('/api/v1/feed')->assertOk();
    }
}
