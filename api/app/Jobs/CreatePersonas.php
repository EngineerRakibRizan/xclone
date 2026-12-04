<?php

namespace App\Jobs;

use App\Ai\Persona\PersonaFactory;
use App\Models\Network;
use App\Models\PersonaBatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Creates a batch of automated profiles in the background, a chunk at a
 * time, so thousands can be made without holding up a web request. Each
 * chunk updates the batch's progress, which the dashboard polls.
 *
 * The job is safe to retry: it only ever creates the shortfall between what
 * was asked for and what already exists, so a restart never doubles up.
 */
class CreatePersonas implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $batchId)
    {
        $this->onQueue('default');
    }

    public function handle(PersonaFactory $factory): void
    {
        $batch = PersonaBatch::find($this->batchId);

        if (! $batch || $batch->done()) {
            return;
        }

        $network = $batch->network_id ? Network::find($batch->network_id) : null;
        $batch->update(['status' => 'running']);

        try {
            // Names are made first, then the remainder with generated names.
            $names = array_values($batch->topics['names'] ?? []);
            $interests = array_values(array_filter($batch->topics['interests'] ?? []));

            while ($batch->created < $batch->requested) {
                $remaining = $batch->requested - $batch->created;
                $size = min(PersonaBatch::CHUNK, $remaining);

                // Use up the typed names first, across the run's chunks.
                $slice = array_slice($names, $batch->created, $size);
                $generated = $size - count($slice);

                $made = $factory->create($generated, $interests, $network, $slice, $batch->name_style, $batch->languages ?? ['en']);

                $batch->increment('created', $made->count());
                $batch->refresh();

                // If a chunk made fewer than asked (names ran into clashes), stop looping.
                if ($made->count() < $size) {
                    break;
                }
            }

            $batch->update(['status' => 'done']);
        } catch (Throwable $e) {
            report($e);
            $batch->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
        }
    }

    public function failed(Throwable $e): void
    {
        PersonaBatch::whereKey($this->batchId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
