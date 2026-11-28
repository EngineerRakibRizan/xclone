<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * While a request for a network is being served, limit a model's queries to
 * shared rows (no network) and that network's own rows.
 */
class NetworkScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $networkId = app(CurrentNetwork::class)->id();

        if ($networkId === null) {
            return;
        }

        $column = $model->qualifyColumn('network_id');

        $builder->where(fn ($query) => $query->whereNull($column)->orWhere($column, $networkId));
    }
}
