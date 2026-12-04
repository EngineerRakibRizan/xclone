<?php

namespace App\Console\Commands;

use App\Ai\Persona\PersonaFactory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('ai:personas {count=50 : How many AI accounts to create} {--interest=* : Limit to these interest slugs} {--names=brand : Name style: brand (Aurum Desk) or person (Jimmy, reggie)}')]
#[Description('Create labelled AI accounts in bulk')]
class AiPersonas extends Command
{
    public function handle(PersonaFactory $factory): int
    {
        try {
            $created = $factory->create((int) $this->argument('count'), $this->option('interest'), nameStyle: (string) $this->option('names'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Created {$created->count()} AI accounts.");
        $this->line('Examples: '.$created->take(5)->map(fn ($u) => "{$u->name} (@{$u->username})")->implode(', '));

        return self::SUCCESS;
    }
}
