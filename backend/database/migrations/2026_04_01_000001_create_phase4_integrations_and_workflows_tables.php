<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. OAuth States (CSRF-resistant state & PKCE verification)
        Schema::create('integration_oauth_states', function (Blueprint $table) {
            $table->id();
            $table->string('state', 96)->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 64);
            $table->string('code_verifier', 128)->nullable(); // PKCE
            $table->string('redirect_uri')->nullable();
            $table->json('scopes')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'provider']);
        });

        // 2. Extend existing `integrations` table with OAuth & health fields
        Schema::table('integrations', function (Blueprint $table) {
            $table->string('category', 64)->default('communication')->after('provider');
            $table->string('auth_method', 32)->default('oauth2')->after('category');
            $table->json('scopes')->nullable()->after('settings');
            $table->timestamp('token_expires_at')->nullable()->after('last_synced_at');
            $table->text('last_error')->nullable()->after('token_expires_at');
        });

        // 3. Workflow Versions, Executions & Templates (reusing existing `workflows` table)
        Schema::create('workflow_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained('workflows')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('nodes')->nullable();
            $table->json('edges')->nullable();
            $table->json('trigger_config')->nullable();
            $table->string('change_summary')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workflow_id', 'version_number']);
        });

        Schema::create('workflow_executions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('workflow_id')->constrained('workflows')->cascadeOnDelete();
            $table->foreignId('triggered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trigger_type', 40)->default('manual'); // manual, scheduled, webhook, event
            $table->string('status', 32)->default('pending'); // pending, running, paused, awaiting_approval, completed, failed, cancelled
            $table->json('input_payload')->nullable();
            $table->json('context_state')->nullable();
            $table->json('step_logs')->nullable();
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->unsignedTinyInteger('max_retries')->default(3);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'workflow_id', 'status']);
        });

        Schema::create('workflow_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->string('category', 80);
            $table->text('description')->nullable();
            $table->json('definition'); // nodes, edges, trigger_config
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 4. Autonomous Execution Plans
        Schema::create('autonomous_execution_plans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('objective', 500);
            $table->string('mode', 32)->default('supervised'); // supervised, semi_autonomous, autonomous
            $table->string('status', 32)->default('planned'); // planned, running, paused, awaiting_approval, completed, failed, cancelled
            $table->json('subtasks')->nullable();
            $table->json('budget_limits')->nullable(); // max_credits, max_tool_calls, max_delegations, max_duration_seconds
            $table->json('execution_report')->nullable();
            $table->unsignedInteger('credits_consumed')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('autonomous_execution_plans');
        Schema::dropIfExists('workflow_templates');
        Schema::dropIfExists('workflow_executions');
        Schema::dropIfExists('workflow_versions');

        Schema::table('integrations', function (Blueprint $table) {
            $table->dropColumn(['category', 'auth_method', 'scopes', 'token_expires_at', 'last_error']);
        });

        Schema::dropIfExists('integration_oauth_states');
    }
};
