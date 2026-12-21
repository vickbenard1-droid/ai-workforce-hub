<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\AuditLogger;
use App\Services\Billing\PaystackPaymentAdapter;
use App\Services\Billing\StripePaymentAdapter;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit
    ) {}

    public function overview(): JsonResponse
    {
        $tenant = $this->tenantContext->get();
        $subscription = Subscription::with('plan')->whereIn('status', ['active', 'trialing'])->latest()->first();
        $wallet = CreditWallet::first();
        $transactions = CreditTransaction::latest()->limit(25)->get();
        $plans = SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get();

        return response()->json([
            'subscription' => $subscription,
            'wallet' => $wallet,
            'transactions' => $transactions,
            'plans' => $plans,
            'supported_gateways' => ['stripe', 'paystack'],
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_slug' => ['required', 'string', 'exists:subscription_plans,slug'],
            'billing_cycle' => ['required', 'in:monthly,annual'],
            'payment_gateway' => ['required', 'in:stripe,paystack'],
        ]);

        $tenant = $this->tenantContext->get();
        $plan = SubscriptionPlan::where('slug', $validated['plan_slug'])->where('is_active', true)->firstOrFail();

        $adapter = $validated['payment_gateway'] === 'paystack'
            ? new PaystackPaymentAdapter()
            : new StripePaymentAdapter();

        $gatewayInit = $adapter->initializeSubscription($tenant, $plan, $validated['billing_cycle'], $request->user()->email);

        $subscription = DB::transaction(function () use ($tenant, $plan, $validated, $gatewayInit, $request) {
            Subscription::whereIn('status', ['active', 'trialing'])->update(['status' => 'canceled', 'canceled_at' => now()]);

            $sub = Subscription::create([
                'tenant_id' => $tenant->id,
                'subscription_plan_id' => $plan->id,
                'billing_cycle' => $validated['billing_cycle'],
                'status' => 'active',
                'payment_gateway' => $validated['payment_gateway'],
                'gateway_subscription_id' => $gatewayInit['reference'],
                'amount' => $gatewayInit['amount'],
                'currency' => $plan->currency,
                'current_period_start' => now(),
                'current_period_end' => $validated['billing_cycle'] === 'annual' ? now()->addYear() : now()->addMonth(),
                'metadata' => ['gateway_mode' => $gatewayInit['mode']],
            ]);

            $wallet = CreditWallet::firstOrCreate(
                ['tenant_id' => $tenant->id],
                ['balance' => 0, 'lifetime_credited' => 0, 'lifetime_debited' => 0]
            );

            $wallet->balance += $plan->monthly_credits;
            $wallet->lifetime_credited += $plan->monthly_credits;
            $wallet->save();

            CreditTransaction::create([
                'tenant_id' => $tenant->id,
                'credit_wallet_id' => $wallet->id,
                'user_id' => $request->user()->id,
                'type' => 'grant',
                'amount' => $plan->monthly_credits,
                'balance_after' => $wallet->balance,
                'reference_type' => 'Subscription',
                'reference_id' => $sub->id,
                'description' => "Plan upgrade credit grant: {$plan->name} ({$validated['billing_cycle']})",
            ]);

            return $sub;
        });

        $this->audit->log('billing.subscribed', 'Subscription', $subscription->id, [
            'plan' => $plan->slug,
            'gateway' => $validated['payment_gateway'],
            'billing_cycle' => $validated['billing_cycle'],
        ]);

        return response()->json([
            'subscription' => $subscription->load('plan'),
            'gateway_checkout' => $gatewayInit,
        ], 201);
    }
}
