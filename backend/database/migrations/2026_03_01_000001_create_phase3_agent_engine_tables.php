<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Agent Memory System (Session, Episodic, Semantic, Procedural)
        Schema::create('agent_memories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('memory_type', 32); // session, episodic, semantic, procedural
            $table->string('scope', 32)->default('agent'); // agent, workspace
            $table->string('title', 200)->nullable();
            $table->longText('content');
            $table->json('embedding_vector')->nullable(); // JSON vector for portable cosine similarity; pgvector-compatible
            $table->json('tags')->nullable();
            $table->float('relevance_score')->default(1.0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'memory_type', 'scope']);
            $table->index(['tenant_id', 'agent_id', 'memory_type']);
        });

        // 2. Central Tool Definitions & Tool Execution Logs
        Schema::create('tool_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('tool_key', 100)->unique();
            $table->string('name', 120);
            $table->text('description');
            $table->string('category', 64); // communication, documents, research, development, files, scheduling, social_media, analytics, infrastructure
            $table->string('permission_level', 32)->default('read'); // read, write, execute, admin
            $table->json('input_schema')->nullable();
            $table->json('output_schema')->nullable();
            $table->json('auth_config')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->unsignedInteger('timeout_seconds')->default(30);
            $table->unsignedTinyInteger('max_retries')->default(2);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_enabled']);
        });

        Schema::create('tool_executions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tool_key', 100);
            $table->string('status', 32)->default('pending'); // pending, awaiting_approval, running, succeeded, failed
            $table->json('input_payload')->nullable();
            $table->json('output_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->timestamps();

            $table->index(['tenant_id', 'tool_key', 'status']);
            $table->index(['tenant_id', 'task_id']);
        });

        // 3. Multi-Agent Orchestration: Teams, Delegations, Execution Events
        Schema::create('agent_teams', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('manager_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('name', 120);
            $table->string('department', 100);
            $table->text('description')->nullable();
            $table->text('team_instructions')->nullable();
            $table->json('knowledge_sources')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->index(['tenant_id', 'department']);
        });

        Schema::create('agent_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_team_id')->constrained('agent_teams')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('role', 64)->default('specialist'); // coordinator, manager, specialist
            $table->timestamps();

            $table->unique(['agent_team_id', 'agent_id']);
        });

        Schema::create('agent_delegations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('from_agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('to_agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('parent_task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('delegated_task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->unsignedTinyInteger('depth')->default(1);
            $table->string('status', 32)->default('pending'); // pending, accepted, running, completed, failed, rejected
            $table->text('instructions');
            $table->json('result_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['parent_task_id']);
        });

        Schema::create('execution_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('event_type', 64); // state_change, tool_call, tool_result, delegation, approval_requested, completed, failed
            $table->string('state', 32)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'task_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('execution_events');
        Schema::dropIfExists('agent_delegations');
        Schema::dropIfExists('agent_team_members');
        Schema::dropIfExists('agent_teams');
        Schema::dropIfExists('tool_executions');
        Schema::dropIfExists('tool_definitions');
        Schema::dropIfExists('agent_memories');
    }
};
