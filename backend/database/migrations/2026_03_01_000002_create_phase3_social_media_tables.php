<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Social Brand Profiles
        Schema::create('social_brand_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->text('business_description')->nullable();
            $table->json('products_services')->nullable();
            $table->text('target_audience')->nullable();
            $table->string('brand_voice', 120)->default('Professional & Helpful');
            $table->json('brand_colors')->nullable();
            $table->json('competitors')->nullable();
            $table->json('content_objectives')->nullable();
            $table->string('posting_frequency', 80)->default('3 times weekly');
            $table->json('restricted_topics')->nullable();
            $table->text('brand_guidelines')->nullable();
            $table->timestamps();
        });

        // Social Connected Accounts (encrypted OAuth tokens)
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('platform', 32); // instagram, facebook, tiktok, linkedin, youtube, x
            $table->string('account_name', 150);
            $table->string('account_handle', 120)->nullable();
            $table->string('external_account_id', 120)->nullable();
            $table->text('encrypted_access_token')->nullable();
            $table->text('encrypted_refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('permissions')->nullable();
            $table->string('status', 32)->default('disconnected'); // connected, disconnected, expired, error
            $table->timestamps();

            $table->index(['tenant_id', 'platform', 'status']);
        });

        // Social Content & Calendar Posts
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('social_account_id')->nullable()->constrained('social_accounts')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('platform', 32); // instagram, facebook, tiktok, linkedin, youtube, x
            $table->string('content_type', 40)->default('single_image'); // single_image, carousel, reel, video_script, story, youtube_short, linkedin_post
            $table->string('campaign_name', 150)->nullable();
            $table->string('title', 200)->nullable();
            $table->longText('caption');
            $table->json('hashtags')->nullable();
            $table->json('media_assets')->nullable();
            $table->string('call_to_action', 200)->nullable();
            $table->string('status', 32)->default('draft'); // draft, awaiting_approval, approved, scheduled, published, failed
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('external_post_id', 150)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'scheduled_at']);
            $table->index(['tenant_id', 'platform']);
        });

        // Social Analytics Snapshots
        Schema::create('social_analytics_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('social_account_id')->nullable()->constrained('social_accounts')->nullOnDelete();
            $table->foreignId('social_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->string('platform', 32);
            $table->date('snapshot_date');
            $table->unsignedInteger('reach')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('engagement')->default(0);
            $table->unsignedInteger('likes')->default(0);
            $table->unsignedInteger('comments')->default(0);
            $table->unsignedInteger('shares')->default(0);
            $table->unsignedInteger('video_views')->default(0);
            $table->unsignedInteger('followers')->default(0);
            $table->decimal('ctr', 6, 3)->default(0);
            $table->unsignedInteger('conversions')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'platform', 'snapshot_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_analytics_snapshots');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_accounts');
        Schema::dropIfExists('social_brand_profiles');
    }
};
