<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use App\Services\TenantManager;

class TenantScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        $tenantManager = app(TenantManager::class);

        if ($tenantManager->hasTenant()) {
            $builder->where($model->getTable() . '.tenant_id', $tenantManager->getTenantId());
        } elseif (!app()->runningInConsole()) {
            // Fail closed in HTTP context when no tenant context is active.
            $builder->whereRaw('1 = 0');
        }
    }
}
