<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete(); // null = platform agent
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->string('department', 80)->default('General');
            $table->text('description')->nullable();
            $table->longText('system_instructions');
            $table->text('personality')->nullable();
            $table->text('operational_instructions')->nullable();
            $table->json('knowledge_sources')->nullable();
            $table->json('memory_config')->nullable();
            $table->json('execution_limits')->nullable(); // max_tokens, max_steps, timeout_seconds, require_approval
            $table->boolean('is_platform_agent')->default(false);
            $table->string('status', 32)->default('active'); // active, inactive, archived
            $table->unsignedInteger('current_version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
            $table->index(['is_platform_agent', 'status']);
            $table->index(['department', 'status']);
        });

        Schema::create('agent_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();
            $table->longText('system_instructions');
            $table->text('personality')->nullable();
            $table->text('operational_instructions')->nullable();
            $table->json('config_snapshot')->nullable();
            $table->string('change_summary')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['agent_id', 'version_number']);
        });

        Schema::create('agent_tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('tool_key', 100);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->json('config')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['agent_id', 'tool_key']);
        });

        Schema::create('agent_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('permission_key', 100); // e.g., knowledge.read, email.draft, crm.update
            $table->boolean('is_allowed')->default(true);
            $table->boolean('requires_human_approval')->default(false);
            $table->timestamps();

            $table->unique(['agent_id', 'permission_key']);
        });

        Schema::create('agent_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->json('messages')->nullable();
            $table->unsignedInteger('total_tokens')->default(0);
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->index(['tenant_id', 'user_id', 'created_at']);
            $table->index(['tenant_id', 'agent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_sessions');
        Schema::dropIfExists('agent_permissions');
        Schema::dropIfExists('agent_tools');
        Schema::dropIfExists('agent_versions');
        Schema::dropIfExists('agents');
    }
};
