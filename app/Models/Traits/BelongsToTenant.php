<?php

namespace App\Models\Traits;

use App\Models\Scopes\TenantScope;
use App\Services\TenantManager;

trait BelongsToTenant
{
    /**
     * Boot the belongs to tenant trait for a model.
     */
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            $tenantManager = app(TenantManager::class);
            if ($tenantManager->hasTenant()) {
                // Always enforce active tenant context so mass-assigned tenant_id cannot override isolation.
                $model->tenant_id = $tenantManager->getTenantId();
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('tenant_id') && $model->getOriginal('tenant_id') !== null) {
                throw new \LogicException('Cannot reassign tenant_id on an existing tenant-scoped record.');
            }
        });
    }
}
