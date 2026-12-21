<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function registerBusiness(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'business_name' => ['required', 'string', 'max:150'],
            'industry' => ['nullable', 'string', 'max:100'],
            'plan_slug' => ['nullable', 'string', 'exists:subscription_plans,slug'],
            'billing_cycle' => ['nullable', 'in:monthly,annual'],
        ]);

        $result = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'status' => 'active',
                'last_login_at' => now(),
            ]);

            $tenant = Tenant::create([
                'name' => $validated['business_name'],
                'industry' => $validated['industry'] ?? 'Technology',
                'status' => 'active',
                'owner_user_id' => $user->id,
                'settings' => [
                    'timezone' => 'UTC',
                    'require_approval_for_high_risk' => true,
                ],
            ]);

            $ownerRole = Role::firstOrCreate(
                ['name' => 'owner'],
                ['display_name' => 'Workspace Owner', 'scope' => 'tenant', 'description' => 'Full workspace ownership']
            );

            TenantMembership::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role_id' => $ownerRole->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $plan = SubscriptionPlan::where('slug', $validated['plan_slug'] ?? 'starter')->first()
                ?? SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->first();

            $billingCycle = $validated['billing_cycle'] ?? 'monthly';
            $initialCredits = $plan ? $plan->monthly_credits : 1000;

            $wallet = CreditWallet::create([
                'tenant_id' => $tenant->id,
                'balance' => $initialCredits,
                'lifetime_credited' => $initialCredits,
                'lifetime_debited' => 0,
            ]);

            CreditTransaction::create([
                'tenant_id' => $tenant->id,
                'credit_wallet_id' => $wallet->id,
                'user_id' => $user->id,
                'type' => 'grant',
                'amount' => $initialCredits,
                'balance_after' => $initialCredits,
                'description' => 'Initial workspace subscription credit grant',
            ]);

            if ($plan) {
                Subscription::create([
                    'tenant_id' => $tenant->id,
                    'subscription_plan_id' => $plan->id,
                    'billing_cycle' => $billingCycle,
                    'status' => 'active',
                    'payment_gateway' => 'manual',
                    'amount' => $billingCycle === 'annual' ? $plan->annual_price : $plan->monthly_price,
                    'currency' => $plan->currency,
                    'current_period_start' => now(),
                    'current_period_end' => $billingCycle === 'annual' ? now()->addYear() : now()->addMonth(),
                ]);
            }

            return compact('user', 'tenant');
        });

        $token = $result['user']->createToken('web-app')->plainTextToken;

        $this->audit->log(
            'business.registered',
            'Tenant',
            $result['tenant']->id,
            ['business_name' => $result['tenant']->name],
            $result['tenant']->id,
            $result['user']->id,
            $request
        );

        return response()->json([
            'token' => $token,
            'user' => $this->formatUser($result['user']),
            'workspace' => $result['tenant'],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Your account is not active.'], 403);
        }

        $user->update(['last_login_at' => now()]);
        $token = $user->createToken('web-app')->plainTextToken;

        $this->audit->log('auth.login', 'User', $user->id, [], null, $user->id, $request);

        return response()->json([
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        $this->audit->log('auth.logout', 'User', $user->id, [], null, $user->id, $request);

        return response()->json(['message' => 'Logged out successfully.']);
    }

    private function formatUser(User $user): array
    {
        $memberships = TenantMembership::with(['tenant', 'role.permissions'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get()
            ->map(fn (TenantMembership $m) => [
                'tenant_id' => $m->tenant_id,
                'tenant_uuid' => $m->tenant?->uuid,
                'tenant_name' => $m->tenant?->name,
                'tenant_slug' => $m->tenant?->slug,
                'role' => $m->role?->name,
                'role_display' => $m->role?->display_name,
                'permissions' => $m->role?->permissions->pluck('name')->values() ?? [],
            ]);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_super_admin' => $user->is_super_admin,
            'status' => $user->status,
            'workspaces' => $memberships,
        ];
    }
}
