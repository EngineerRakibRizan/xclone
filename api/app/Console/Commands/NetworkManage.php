<?php

namespace App\Console\Commands;

use App\Models\Network;
use App\Models\User;
use App\Networks\NetworkProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('network:manage {action : list, suspend or reactivate} {slug? : The network\'s subdomain}')]
#[Description('List networks, or suspend or reactivate one')]
class NetworkManage extends Command
{
    public function handle(NetworkProvisioner $provisioner): int
    {
        $action = $this->argument('action');

        if ($action === 'list') {
            $this->table(
                ['Subdomain', 'Name', 'Status', 'People', 'Created'],
                Network::query()->orderBy('id')->get()->map(fn (Network $network) => [
                    $network->slug,
                    $network->name,
                    $network->status,
                    User::query()->people()->where('network_id', $network->id)->count(),
                    $network->created_at->toDateString(),
                ])->all(),
            );

            return self::SUCCESS;
        }

        if (! in_array($action, ['suspend', 'reactivate'], true)) {
            $this->error('The action must be list, suspend or reactivate.');

            return self::FAILURE;
        }

        $network = Network::query()->where('slug', (string) $this->argument('slug'))->first();

        if (! $network) {
            $this->error('No network has that subdomain.');

            return self::FAILURE;
        }

        $action === 'suspend' ? $provisioner->suspend($network) : $provisioner->reactivate($network);
        $this->info("\"{$network->name}\" is now {$network->fresh()->status}.");

        return self::SUCCESS;
    }
}
