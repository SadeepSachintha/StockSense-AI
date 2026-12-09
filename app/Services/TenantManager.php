<?php

namespace App\Services;

class TenantManager
{
    protected ?string $tenantId = null;

    /**
     * Set the active tenant ID.
     */
    public function setTenantId(string $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    /**
     * Get the active tenant ID.
     */
    public function getTenantId(): ?string
    {
        return $this->tenantId;
    }

    /**
     * Get the active tenant ID, throwing if no tenant context is active.
     */
    public function getTenantIdOrFail(): string
    {
        if ($this->tenantId === null || $this->tenantId === '') {
            throw new \RuntimeException('No active tenant context is set.');
        }

        return $this->tenantId;
    }

    /**
     * Clear the active tenant context.
     */
    public function clear(): void
    {
        $this->tenantId = null;
    }

    /**
     * Execute a callback strictly scoped to the given tenant ID and restore prior state.
     */
    public function runForTenant(string $tenantId, callable $callback): mixed
    {
        $previous = $this->tenantId;
        $this->setTenantId($tenantId);

        try {
            return $callback();
        } finally {
            $this->tenantId = $previous;
        }
    }

    /**
     * Prefix a cache key with the active tenant namespace.
     */
    public function cacheKey(string $key): string
    {
        return 'tenant:' . $this->getTenantIdOrFail() . ':' . ltrim($key, ':');
    }

    /**
     * Check if a tenant is currently set.
     */
    public function hasTenant(): bool
    {
        return !is_null($this->tenantId) && $this->tenantId !== '';
    }
}
