<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Support\Str;

class StripePaymentAdapter implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'stripe';
    }

    public function initializeSubscription(Tenant $tenant, SubscriptionPlan $plan, string $billingCycle, string $email): array
    {
        $amount = $billingCycle === 'annual' ? $plan->annual_price : $plan->monthly_price;
        $priceId = $billingCycle === 'annual' ? $plan->stripe_annual_price_id : $plan->stripe_monthly_price_id;

        return [
            'gateway' => 'stripe',
            'mode' => config('services.stripe.secret') ? 'live_ready' : 'sandbox_stub',
            'reference' => 'sub_stripe_' . Str::lower(Str::random(14)),
            'price_id' => $priceId,
            'amount' => $amount,
            'currency' => $plan->currency,
            'checkout_url' => config('app.url') . '/billing/stripe/checkout?ref=' . Str::random(12),
        ];
    }
}
