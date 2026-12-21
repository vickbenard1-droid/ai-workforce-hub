<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Support\Str;

interface PaymentGatewayInterface
{
    public function gatewayName(): string;

    public function initializeSubscription(Tenant $tenant, SubscriptionPlan $plan, string $billingCycle, string $email): array;
}
