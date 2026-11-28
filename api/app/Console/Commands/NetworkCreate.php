<?php

namespace App\Console\Commands;

use App\Networks\NetworkProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('network:create
    {name : The business name, e.g. "XYZ Trading"}
    {--slug= : Subdomain to use instead of one made from the name}
    {--accent= : Brand colour as hex, e.g. #2f6fed}
    {--headline= : Landing page headline}
    {--intro= : Landing page introduction}
    {--logo= : Path to a PNG, JPEG or WebP logo, at most 1 MB}
    {--admin-email= : Create a network administrator with this email}
    {--admin-name= : The administrator\'s name}')]
#[Description('Create a complete, branded social network for a business')]
class NetworkCreate extends Command
{
    public function handle(NetworkProvisioner $provisioner): int
    {
        try {
            $result = $provisioner->create($this->argument('name'), [
                'slug' => $this->option('slug'),
                'accent_color' => $this->option('accent'),
                'headline' => $this->option('headline'),
                'intro' => $this->option('intro'),
                'logo' => $this->option('logo'),
                'admin_email' => $this->option('admin-email'),
                'admin_name' => $this->option('admin-name'),
            ]);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $network = $result['network'];
        $this->info("Created \"{$network->name}\".");
        $this->line('Address: '.$network->slug.'.'.config('xclone.root_domain'));

        if ($result['admin']) {
            $this->newLine();
            $this->line('Administrator sign-in (shown once, change the password after first sign-in):');
            $this->line('  Email:    '.$result['admin']->getAttributes()['email']);
            $this->line('  Password: '.$result['admin_password']);
        }

        return self::SUCCESS;
    }
}
