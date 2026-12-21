<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Support\Str;

class PaystackPaymentAdapter implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'paystack';
    }

    public function initializeSubscription(Tenant $tenant, SubscriptionPlan $plan, string $billingCycle, string $email): array
    {
        $amount = $billingCycle === 'annual' ? $plan->annual_price : $plan->monthly_price;
        $planCode = $billingCycle === 'annual' ? $plan->paystack_annual_plan_code : $plan->paystack_monthly_plan_code;

        return [
            'gateway' => 'paystack',
            'mode' => config('services.paystack.secret_key') ? 'live_ready' : 'sandbox_stub',
            'reference' => 'sub_paystack_' . Str::lower(Str::random(14)),
            'plan_code' => $planCode,
            'amount' => $amount,
            'currency' => $plan->currency,
            'authorization_url' => config('app.url') . '/billing/paystack/checkout?ref=' . Str::random(12),
        ];
    }
}
