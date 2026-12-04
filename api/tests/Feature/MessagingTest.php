<?php

namespace Tests\Feature;

use App\Models\AiAction;
use App\Models\Conversation;
use App\Models\Network;
use App\Models\User;
use App\Networks\NetworkPersonas;
use App\Social\Engagement;
use App\Tenancy\CurrentNetwork;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Private messages, and the operator console that answers the ones sent to
 * AI accounts.
 */
class MessagingTest extends TestCase
{
    use RefreshDatabase;

    private Network $acme;

    private Network $globex;

    private User $alice;

    private User $bob;

    private User $carol;

    private User $operator;

    private User $outsider;

    private User $persona;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InterestSeeder::class);
        config(['ai.text.driver' => 'template']);

        $this->acme = Network::factory()->create(['slug' => 'acme']);
        $this->globex = Network::factory()->create(['slug' => 'globex']);

        $adult = ['birthdate' => '1990-01-01'];
        $this->alice = User::factory()->in($this->acme)->create(['username' => 'alice'] + $adult);
        $this->bob = User::factory()->in($this->acme)->create(['username' => 'bob'] + $adult);
        $this->carol = User::factory()->in($this->acme)->create(['username' => 'carol'] + $adult);
        $this->operator = User::factory()->in($this->acme)->create(['username' => 'olivia', 'name' => 'Olivia Operator'] + $adult);
        $this->operator->forceFill(['role' => 'operator'])->save();
        $this->outsider = User::factory()->in($this->globex)->create(['username' => 'gina'] + $adult);
        $this->outsider->forceFill(['role' => 'network_admin'])->save();

        $this->persona = app(NetworkPersonas::class)->create($this->acme, ['Karim Gold Desk'], 0, ['gold-commodities'])['created']->first();
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->onNetwork($user->network_id === $this->acme->id ? $this->acme : $this->globex)
            ->withToken($user->createToken('web')->plainTextToken);
    }

    private function open(User $from, string $username): int
    {
        return $this->as($from)->postJson('/api/v1/conversations', ['username' => $username])->assertOk()->json('data.id');
    }

    // --- Between two people ----------------------------------------------------

    public function test_two_members_exchange_private_messages(): void
    {
        $id = $this->open($this->alice, 'bob');

        $first = $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => '  Hello Bob  '])
            ->assertCreated()->assertJsonPath('data.body', 'Hello Bob')->assertJsonPath('data.mine', true)->assertJsonPath('data.human_assisted', false)
            ->json('data.id');

        // Bob has one unread conversation; Alice, who wrote, has none.
        $this->as($this->bob)->getJson('/api/v1/conversations/unread')->assertJsonPath('data.unread', 1);
        $this->as($this->alice)->getJson('/api/v1/conversations/unread')->assertJsonPath('data.unread', 0);
        $this->as($this->bob)->getJson('/api/v1/conversations')->assertOk()
            ->assertJsonPath('data.0.with.username', 'alice')->assertJsonPath('data.0.unread', true)->assertJsonPath('data.0.assisted', false);

        // Opening it reads it. Opening the same pair again finds the same conversation.
        $this->as($this->bob)->getJson("/api/v1/conversations/{$id}")->assertOk()
            ->assertJsonPath('messages.0.body', 'Hello Bob')->assertJsonPath('messages.0.mine', false);
        $this->as($this->bob)->getJson('/api/v1/conversations/unread')->assertJsonPath('data.unread', 0);
        $this->assertSame($id, $this->open($this->bob, 'alice'));

        $this->as($this->bob)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Hi Alice'])->assertCreated();
        $this->as($this->alice)->getJson("/api/v1/conversations/{$id}?after={$first}")->assertOk()->assertJsonCount(1, 'messages');

        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => ''])->assertUnprocessable();
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => str_repeat('a', 1001)])->assertUnprocessable();
        $this->as($this->alice)->postJson('/api/v1/conversations', ['username' => 'alice'])->assertUnprocessable();
    }

    public function test_nobody_else_can_read_a_conversation_between_two_people(): void
    {
        $id = $this->open($this->alice, 'bob');
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Only for Bob'])->assertCreated();

        // Another member, an operator, and an administrator of another network.
        foreach ([$this->carol, $this->operator, $this->outsider] as $other) {
            $this->as($other)->getJson("/api/v1/conversations/{$id}")->assertNotFound();
            $this->as($other)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Let me in'])->assertNotFound();
            $this->assertSame([], $this->as($other)->getJson('/api/v1/conversations')->json('data'));
        }

        // The operator console holds conversations with AI accounts only.
        $this->assertSame([], $this->as($this->operator)->getJson('/api/v1/console/conversations?filter=all')->json('data'));
        $this->as($this->operator)->getJson("/api/v1/console/conversations/{$id}")->assertNotFound();
        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/reply", ['body' => 'Hi'])->assertNotFound();

        // A member of another network cannot even address someone here.
        $this->as($this->outsider)->postJson('/api/v1/conversations', ['username' => 'alice'])->assertNotFound();

        // And the database refuses on its own account.
        $seen = app(CurrentNetwork::class)->run($this->globex, fn () => [
            DB::table('conversations')->count(), DB::table('messages')->count(), DB::table('conversation_reads')->count(),
        ]);
        $this->assertSame([0, 0, 0], $seen);
    }

    public function test_members_under_18_are_protected(): void
    {
        $teen = User::factory()->in($this->acme)->create(['username' => 'teen', 'birthdate' => now()->subYears(15)->toDateString()]);

        // No private conversations between a minor and an AI account.
        $this->as($teen)->postJson('/api/v1/conversations', ['username' => $this->persona->username])->assertUnprocessable();

        // An adult can write only once the minor follows them.
        $this->as($this->alice)->postJson('/api/v1/conversations', ['username' => 'teen'])->assertUnprocessable();
        app(Engagement::class)->follow($teen, $this->alice);
        $this->as($this->alice)->postJson('/api/v1/conversations', ['username' => 'teen'])->assertOk();

        // The minor can always write first.
        $this->as($teen)->postJson('/api/v1/conversations', ['username' => 'bob'])->assertOk();
    }

    // --- With an AI account: the operator console ------------------------------

    public function test_a_message_to_an_ai_account_waits_for_an_operator(): void
    {
        $id = $this->open($this->alice, $this->persona->username);
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Do you cover silver as well?'])->assertCreated();

        // The member is told who reads this, and nothing answers by itself.
        $this->as($this->alice)->getJson("/api/v1/conversations/{$id}")->assertOk()
            ->assertJsonPath('data.assisted', true)->assertJsonPath('data.with.is_ai', true)->assertJsonCount(1, 'messages');

        // Ordinary members have no console.
        $this->as($this->bob)->getJson('/api/v1/console/summary')->assertForbidden();
        $this->as($this->bob)->getJson("/api/v1/console/conversations/{$id}")->assertForbidden();
        // Nor has another network's administrator, whose console does not contain it.
        $this->as($this->outsider)->getJson('/api/v1/console/summary')->assertOk()->assertJsonPath('data.waiting', 0);
        $this->as($this->outsider)->getJson("/api/v1/console/conversations/{$id}")->assertNotFound();

        $this->as($this->operator)->getJson('/api/v1/console/summary')->assertOk()
            ->assertJsonPath('data.waiting', 1)->assertJsonPath('data.unassigned', 1)->assertJsonPath('data.mine', 0);
        $this->as($this->operator)->getJson('/api/v1/console/conversations')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.member.username', 'alice')
            ->assertJsonPath('data.0.persona.name', 'Karim Gold Desk')->assertJsonPath('data.0.last_message.from_member', true);
        $this->as($this->operator)->getJson("/api/v1/console/conversations/{$id}")->assertOk()->assertJsonPath('messages.0.from_member', true);
    }

    public function test_an_operators_answer_goes_through_the_ai_profile_and_is_marked_human_assisted(): void
    {
        $id = $this->open($this->alice, $this->persona->username);
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Do you cover silver as well?'])->assertCreated();

        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/reply", ['body' => 'Yes, silver too. What would you like to know?'])
            ->assertCreated()->assertJsonPath('data.operator.name', 'Olivia Operator')
            ->assertJsonPath('conversation.waiting_since', null)->assertJsonPath('conversation.assignee.username', 'olivia');

        // What the member sees: from the AI account, marked human-assisted, operator not named.
        $seen = $this->as($this->alice)->getJson("/api/v1/conversations/{$id}")->assertOk()->json();
        $answer = $seen['messages'][1];
        $this->assertSame(['mine' => false, 'human_assisted' => true], ['mine' => $answer['mine'], 'human_assisted' => $answer['human_assisted']]);
        $this->assertSame('Yes, silver too. What would you like to know?', $answer['body']);
        $this->assertStringNotContainsString('Olivia', json_encode($seen));
        $this->assertStringNotContainsString('olivia', json_encode($seen));
        $this->as($this->alice)->getJson('/api/v1/conversations')->assertJsonPath('data.0.with.name', 'Karim Gold Desk');

        // The stored message is the AI account's, with the operator on record.
        $stored = DB::table('messages')->where('conversation_id', $id)->orderByDesc('id')->first();
        $this->assertSame([$this->persona->id, $this->operator->id], [$stored->sender_id, $stored->sent_by_operator_id]);

        $this->as($this->operator)->getJson('/api/v1/console/summary')->assertJsonPath('data.waiting', 0)->assertJsonPath('data.all', 1);

        // A new message from the member puts it back in the queue, now in the operator's own list.
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Thanks!'])->assertCreated();
        $this->as($this->operator)->getJson('/api/v1/console/summary')->assertJsonPath('data.waiting', 1)->assertJsonPath('data.mine', 1)->assertJsonPath('data.unassigned', 0);
        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/settle")->assertOk();
        $this->as($this->operator)->getJson('/api/v1/console/summary')->assertJsonPath('data.waiting', 0);

        // The member cannot pretend to be the AI account's side, and an AI account cannot be signed in as.
        $this->assertSame(0, DB::table('messages')->where('conversation_id', $id)->where('sender_id', $this->persona->id)->whereNull('sent_by_operator_id')->count());
    }

    public function test_operators_assign_conversations_and_keep_notes_the_member_never_sees(): void
    {
        $admin = User::factory()->in($this->acme)->create(['username' => 'adam', 'birthdate' => '1985-01-01']);
        $admin->forceFill(['role' => 'network_admin'])->save();

        $id = $this->open($this->alice, $this->persona->username);
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Hello?'])->assertCreated();

        $this->as($admin)->putJson("/api/v1/console/conversations/{$id}/assignee", ['operator_id' => $this->operator->id])
            ->assertOk()->assertJsonPath('data.assignee.username', 'olivia');
        $this->as($this->operator)->getJson('/api/v1/console/conversations?filter=mine')->assertJsonPath('meta.total', 1);
        $this->as($admin)->getJson('/api/v1/console/conversations?filter=mine')->assertJsonPath('meta.total', 0);
        $this->as($admin)->getJson('/api/v1/console/conversations?filter=unassigned')->assertJsonPath('meta.total', 0);

        // Only this network's operators can be assigned.
        $this->as($admin)->putJson("/api/v1/console/conversations/{$id}/assignee", ['operator_id' => $this->bob->id])->assertUnprocessable();
        $this->as($admin)->putJson("/api/v1/console/conversations/{$id}/assignee", ['operator_id' => $this->outsider->id])->assertUnprocessable();
        $this->as($admin)->putJson("/api/v1/console/conversations/{$id}/assignee", ['operator_id' => null])->assertOk()->assertJsonPath('data.assignee', null);

        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/notes", ['body' => 'Asked about silver last week too.'])
            ->assertCreated()->assertJsonPath('data.author', 'Olivia Operator');
        $this->as($admin)->getJson("/api/v1/console/conversations/{$id}")->assertJsonPath('notes.0.body', 'Asked about silver last week too.');
        $this->assertStringNotContainsString('silver last week', json_encode($this->as($this->alice)->getJson("/api/v1/conversations/{$id}")->json()));

        $summary = $this->as($admin)->getJson('/api/v1/console/summary')->json('data');
        $this->assertEqualsCanonicalizing(['adam', 'olivia'], array_column($summary['operators'], 'username'));
        $this->assertSame(['Karim Gold Desk'], array_column($summary['personas'], 'name'));
    }

    public function test_an_ai_suggestion_is_a_draft_that_is_never_sent_by_itself(): void
    {
        $id = $this->open($this->alice, $this->persona->username);
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Do you cover silver as well?'])->assertCreated();

        $text = $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/suggest")->assertOk()->json('data.text');

        $this->assertNotSame('', trim($text));
        $this->assertSame(1, DB::table('messages')->where('conversation_id', $id)->count());
        $this->assertSame(1, AiAction::query()->where('type', 'suggestion')->where('network_id', $this->acme->id)->count());

        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/reply", ['body' => $text, 'from_suggestion' => true])->assertCreated();
        $this->assertTrue((bool) DB::table('messages')->where('conversation_id', $id)->orderByDesc('id')->value('from_suggestion'));
        // Still marked human-assisted: a person read it and chose to send it.
        $this->as($this->alice)->getJson("/api/v1/conversations/{$id}")->assertJsonPath('messages.1.human_assisted', true);

        // Software does not draft an answer to someone in distress.
        $this->as($this->alice)->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'I lost everything and I want to end it all.'])->assertCreated();
        $this->as($this->operator)->postJson("/api/v1/console/conversations/{$id}/suggest")->assertUnprocessable();

        $this->as($this->bob)->postJson("/api/v1/console/conversations/{$id}/suggest")->assertForbidden();
    }

    public function test_a_shared_ai_account_is_answered_by_the_members_own_network(): void
    {
        $shared = User::factory()->ai()->create(['username' => 'shared_desk']);

        $acme = $this->open($this->alice, 'shared_desk');
        $globex = $this->open($this->outsider, 'shared_desk');
        $this->as($this->alice)->postJson("/api/v1/conversations/{$acme}/messages", ['body' => 'From Acme'])->assertCreated();
        $this->as($this->outsider)->postJson("/api/v1/conversations/{$globex}/messages", ['body' => 'From Globex'])->assertCreated();

        $this->assertNotSame($acme, $globex);
        // Each network's operators see their own member's conversation only.
        $this->assertSame([$acme], array_column($this->as($this->operator)->getJson('/api/v1/console/conversations')->json('data'), 'id'));
        $this->assertSame([$globex], array_column($this->as($this->outsider)->getJson('/api/v1/console/conversations')->json('data'), 'id'));
        $this->as($this->operator)->getJson("/api/v1/console/conversations/{$globex}")->assertNotFound();
        $this->assertSame($this->globex->id, Conversation::query()->withoutGlobalScopes()->find($globex)->network_id);
    }
}
