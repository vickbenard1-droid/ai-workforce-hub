<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantMembership;

class TenantContext
{
    private ?Tenant $tenant = null;
    private ?TenantMembership $membership = null;

    public function set(?Tenant $tenant, ?TenantMembership $membership = null): void
    {
        $this->tenant = $tenant;
        $this->membership = $membership;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function membership(): ?TenantMembership
    {
        return $this->membership;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->membership = null;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }
}
