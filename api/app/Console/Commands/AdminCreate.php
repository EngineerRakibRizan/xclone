<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('admin:create {email : The administrator\'s email address} {--name=Administrator} {--password= : Leave out to have one generated}')]
#[Description('Create a platform administrator who can sign in to the dashboard')]
class AdminCreate extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        if (PlatformAdmin::query()->where('email', $email)->exists()) {
            $this->error('An administrator with that email already exists.');

            return self::FAILURE;
        }

        $password = $this->option('password') ?: Str::password(20, symbols: false);

        if (strlen($password) < 12) {
            $this->error('Choose a password of at least 12 characters.');

            return self::FAILURE;
        }

        PlatformAdmin::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);

        $this->info('Platform administrator created.');
        $this->line('Dashboard: '.str_replace('{network}', 'admin', config('xclone.network_url')));
        $this->line('Email:     '.$email);

        if (! $this->option('password')) {
            $this->line('Password:  '.$password.'   (shown once)');
        }

        return self::SUCCESS;
    }
}
