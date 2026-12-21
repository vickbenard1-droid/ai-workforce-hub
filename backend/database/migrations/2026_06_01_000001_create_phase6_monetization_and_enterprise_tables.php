<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend existing `subscription_plans` with enterprise entitlement limits
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedTinyInteger('trial_days')->default(14)->after('currency');
            $table->unsignedInteger('max_departments')->default(3)->after('max_team_members');
            $table->unsignedInteger('max_integrations')->default(3)->after('max_departments');
            $table->unsignedInteger('max_workflows')->default(5)->after('max_integrations');
            $table->unsignedInteger('max_storage_mb')->default(500)->after('max_workflows');
            $table->boolean('api_access')->default(false)->after('allow_custom_agents');
            $table->string('support_level', 40)->default('standard')->after('api_access');
        });

        // 2. Payment Transactions & Replay-Protected Webhook Events
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->string('gateway', 32); // paystack, stripe
            $table->string('gateway_reference', 150)->unique();
            $table->string('type', 32)->default('subscription'); // subscription, credit_purchase, refund
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8)->default('USD');
            $table->string('status', 32)->default('pending'); // pending, succeeded, failed, refunded
            $table->timestamp('verified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['gateway', 'status']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 32);
            $table->string('event_id', 150)->unique(); // Replay protection
            $table->string('event_type', 100);
            $table->boolean('signature_valid')->default(false);
            $table->string('status', 32)->default('processed'); // processed, ignored, failed
            $table->json('payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['gateway', 'event_type']);
        });

        // 3. Atomic Credit Reservations (reserve -> settle / release)
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('credit_wallet_id')->constrained('credit_wallets')->cascadeOnDelete();
            $table->unsignedInteger('reserved_amount');
            $table->unsignedInteger('settled_amount')->default(0);
            $table->string('status', 32)->default('reserved'); // reserved, settled, released
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        // 4. Scoped Developer API Keys (hashed secret, never stored plaintext)
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('key_prefix', 20);
            $table->string('key_hash', 64)->unique(); // SHA-256 hash
            $table->json('scopes')->nullable(); // ["agents:read", "tasks:write", "workflows:execute", "knowledge:search"]
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'revoked_at']);
        });

        // 5. Enterprise Security Policies (IP allowlist, session TTL, SSO config foundation)
        Schema::create('enterprise_security_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->json('ip_allowlist')->nullable();
            $table->unsignedInteger('session_timeout_minutes')->default(120);
            $table->boolean('enforce_mfa')->default(false);
            $table->string('sso_provider', 40)->nullable(); // saml2, oidc (foundation)
            $table->string('verified_domain', 150)->nullable();
            $table->unsignedInteger('audit_retention_days')->default(365);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_security_policies');
        Schema::dropIfExists('api_keys');
        Schema::dropIfExists('credit_reservations');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payment_transactions');

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn(['trial_days', 'max_departments', 'max_integrations', 'max_workflows', 'max_storage_mb', 'api_access', 'support_level']);
        });
    }
};
