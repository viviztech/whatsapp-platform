<?php

namespace App\Models\Concerns;

/**
 * Marks a model as tenant-scoped for the eventual multi-tenant SaaS evolution.
 *
 * v1 is single-vendor: there is no tenants table and tenant_id is always null,
 * so no global scope is applied yet. Every model that carries a `tenant_id`
 * column should use this trait so that switching on multi-tenancy later is a
 * matter of adding the scope here, not touching every model individually.
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        // Intentionally inert in v1. Future multi-tenant version adds:
        // static::addGlobalScope(new TenantScope);
    }
}
