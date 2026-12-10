<?php

namespace App\Jobs;

use App\Ai\Avatars\AvatarGenerator;
use App\Ai\Avatars\AvatarLibrary;
use App\Ai\Avatars\AvatarPlan;
use App\Ai\Avatars\AvatarStore;
use App\Ai\Avatars\AvatarUnavailable;
use App\Models\AvatarBatch;
use App\Models\User;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Gives automated profiles their pictures, one at a time, in the background.
 *
 * It works for a few minutes and then queues itself again, so a run of
 * thousands never hits a time limit. It stops when the asked-for number is
 * made, when the owner stops it, or after several failures in a row (a bad
 * key or no billing would otherwise fail thousands of times).
 */
class GenerateAvatars implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /** Seconds of work before handing over to a fresh job. */
    private const SHIFT = 420;

    private const GIVE_UP_AFTER = 5;

    public function __construct(public int $batchId)
    {
        $this->onQueue('default');
    }

    /** Automated profiles that have not been looked at yet. */
    public static function waiting(): Builder
    {
        return User::query()->withoutGlobalScope(NetworkScope::class)
            ->where('is_ai', true)
            ->whereNull('avatar_path')
            ->whereNull('ai_profile->avatar');
    }

    public function handle(AvatarGenerator $generator, AvatarStore $store, Settings $settings): void
    {
        $batch = AvatarBatch::find($this->batchId);

        if (! $batch || $batch->finished()) {
            return;
        }

        $batch->update(['status' => 'running']);

        if ($settings->get('ai.avatars.source') === 'library') {
            $this->fromLibrary($batch, app(AvatarLibrary::class));

            return;
        }

        $price = (float) $settings->get('ai.avatars.price');
        $started = time();
        $failuresInARow = 0;

        while ($batch->made < $batch->requested) {
            // The owner may have pressed Stop.
            if ($batch->fresh()->status === 'stopped') {
                return;
            }

            if (time() - $started > self::SHIFT) {
                self::dispatch($batch->id);

                return;
            }

            // The busiest profiles are the most seen, so they go first.
            $profile = self::waiting()->orderByDesc('posts_count')->orderBy('id')->first();

            if (! $profile) {
                break;
            }

            $plan = AvatarPlan::for($profile);

            if ($plan['kind'] === AvatarPlan::NONE) {
                // Some accounts never set a picture. Remember, and move on.
                $this->mark($profile, AvatarPlan::NONE);

                continue;
            }

            try {
                $path = $store->save($profile, $generator->generate($plan['prompt']));
                $this->mark($profile, $plan['kind'], $path);
                $batch->increment('made');
                $batch->increment('cost_usd', $price);
                $failuresInARow = 0;
            } catch (AvatarUnavailable $e) {
                $batch->increment('failed');
                $failuresInARow++;

                if ($failuresInARow >= self::GIVE_UP_AFTER) {
                    $batch->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);

                    return;
                }

                // Asked to slow down: wait, then try the same profile again.
                // Anything else: this one profile is skipped for now.
                $e->busy ? Sleep::for(min(60, 15 * $failuresInARow))->seconds() : $this->mark($profile, 'failed');
            }

            $batch->refresh();
        }

        $batch->update(['status' => 'done']);
    }

    /**
     * Hands out the owner's uploaded pictures. Nothing is paid for, so every
     * waiting profile is gone through once, in order; those the library has
     * nothing left for stay waiting until more pictures are uploaded.
     */
    private function fromLibrary(AvatarBatch $batch, AvatarLibrary $library): void
    {
        $after = 0;

        while (true) {
            if ($batch->fresh()->status === 'stopped') {
                return;
            }

            $profiles = self::waiting()->where('id', '>', $after)->orderBy('id')->limit(200)->get();

            if ($profiles->isEmpty()) {
                break;
            }

            foreach ($profiles as $profile) {
                $after = $profile->id;
                $given = $library->assign($profile);

                if ($given === null) {
                    $batch->increment('failed');
                } elseif ($given !== AvatarPlan::NONE) {
                    $batch->increment('made');
                }
            }
        }

        $batch->update(['status' => 'done']);
    }

    private function mark(User $profile, string $kind, ?string $path = null): void
    {
        $profile->ai_profile = [...($profile->ai_profile ?? []), 'avatar' => $kind];

        if ($path) {
            $profile->avatar_path = $path;
        }

        $profile->save();
    }

    public function failed(Throwable $e): void
    {
        AvatarBatch::whereKey($this->batchId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
