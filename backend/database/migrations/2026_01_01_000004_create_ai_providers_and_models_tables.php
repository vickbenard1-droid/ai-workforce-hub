<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 64)->unique(); // openai, anthropic, gemini, hermes, custom
            $table->string('driver', 64); // openai, anthropic, gemini, hermes, openai_compatible
            $table->string('base_url')->nullable();
            $table->string('status', 32)->default('active'); // active, degraded, offline, disabled
            $table->boolean('supports_streaming')->default(true);
            $table->boolean('supports_tools')->default(true);
            $table->boolean('is_platform_enabled')->default(true);
            $table->unsignedInteger('priority')->default(100);
            $table->json('config')->nullable();
            $table->timestamp('last_health_check_at')->nullable();
            $table->timestamps();

            $table->index(['is_platform_enabled', 'status', 'priority']);
        });

        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_provider_id')->constrained('ai_providers')->cascadeOnDelete();
            $table->string('model_key', 128); // e.g., gpt-4o, claude-3-5-sonnet, gemini-2.5-pro
            $table->string('display_name', 128);
            $table->unsignedInteger('context_window')->default(128000);
            $table->unsignedInteger('max_output_tokens')->default(4096);
            $table->decimal('input_cost_per_1k', 10, 6)->default(0);
            $table->decimal('output_cost_per_1k', 10, 6)->default(0);
            $table->unsignedInteger('credits_per_1k_tokens')->default(1);
            $table->json('capabilities')->nullable(); // ["chat", "streaming", "tools", "vision", "json_mode"]
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['ai_provider_id', 'model_key']);
            $table->index(['is_active', 'is_default']);
        });

        Schema::create('provider_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete(); // null = platform-managed
            $table->foreignId('ai_provider_id')->constrained('ai_providers')->cascadeOnDelete();
            $table->string('mode', 32)->default('byok'); // platform, byok
            $table->string('label', 100)->nullable();
            $table->text('encrypted_api_key');
            $table->text('encrypted_extra_config')->nullable();
            $table->string('key_hint', 16)->nullable(); // last 4 chars for safe UI display
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'ai_provider_id', 'is_active']);
            $table->index(['mode', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_credentials');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_providers');
    }
};
