<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\SocialAnalyticsSnapshot;
use App\Models\SocialBrandProfile;
use App\Models\SocialPost;
use App\Services\AuditLogger;
use App\Services\Social\SocialPublishingService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocialMediaController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SocialPublishingService $publishingService,
        private readonly AuditLogger $audit
    ) {}

    public function getBrandProfile(): JsonResponse
    {
        $profile = SocialBrandProfile::first();
        return response()->json(['brand_profile' => $profile]);
    }

    public function upsertBrandProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_description' => ['nullable', 'string'],
            'products_services' => ['nullable', 'array'],
            'target_audience' => ['nullable', 'string'],
            'brand_voice' => ['nullable', 'string', 'max:120'],
            'brand_colors' => ['nullable', 'array'],
            'competitors' => ['nullable', 'array'],
            'content_objectives' => ['nullable', 'array'],
            'posting_frequency' => ['nullable', 'string', 'max:80'],
            'restricted_topics' => ['nullable', 'array'],
            'brand_guidelines' => ['nullable', 'string'],
        ]);

        $profile = SocialBrandProfile::updateOrCreate(
            ['tenant_id' => $this->tenantContext->id()],
            $validated
        );

        return response()->json(['brand_profile' => $profile]);
    }

    public function listAccounts(): JsonResponse
    {
        return response()->json([
            'accounts' => SocialAccount::latest()->get(),
            'supported_platforms' => SocialPublishingService::SUPPORTED_PLATFORMS,
        ]);
    }

    public function connectAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'in:instagram,facebook,tiktok,linkedin,youtube,x'],
            'account_name' => ['required', 'string', 'max:150'],
            'account_handle' => ['nullable', 'string', 'max:120'],
            'external_account_id' => ['nullable', 'string', 'max:120'],
            'access_token' => ['required', 'string', 'min:8'],
        ]);

        $account = SocialAccount::create([
            'tenant_id' => $this->tenantContext->id(),
            'platform' => $validated['platform'],
            'account_name' => $validated['account_name'],
            'account_handle' => $validated['account_handle'] ?? null,
            'external_account_id' => $validated['external_account_id'] ?? null,
            'encrypted_access_token' => $validated['access_token'],
            'status' => 'connected',
        ]);

        $this->audit->log('social.account_connected', 'SocialAccount', $account->id, ['platform' => $account->platform]);

        return response()->json(['account' => $account], 201);
    }

    public function listPosts(Request $request): JsonResponse
    {
        $query = SocialPost::with('account:id,platform,account_name,status')->latest();
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        return response()->json(['posts' => $query->get()]);
    }

    public function storePost(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'in:instagram,facebook,tiktok,linkedin,youtube,x'],
            'social_account_id' => ['nullable', 'integer'],
            'content_type' => ['nullable', 'string', 'max:40'],
            'campaign_name' => ['nullable', 'string', 'max:150'],
            'title' => ['nullable', 'string', 'max:200'],
            'caption' => ['required', 'string'],
            'hashtags' => ['nullable', 'array'],
            'call_to_action' => ['nullable', 'string', 'max:200'],
            'scheduled_at' => ['nullable', 'date'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $post = SocialPost::create([
            ...$validated,
            'tenant_id' => $this->tenantContext->id(),
            'created_by_user_id' => $request->user()->id,
            'status' => 'awaiting_approval',
        ]);

        $this->audit->log('social.post_created', 'SocialPost', $post->id, ['platform' => $post->platform]);

        return response()->json(['post' => $post], 201);
    }

    public function approvePost(int $postId): JsonResponse
    {
        $post = SocialPost::findOrFail($postId);
        $post->update(['status' => $post->scheduled_at ? 'scheduled' : 'approved']);

        $this->audit->log('social.post_approved', 'SocialPost', $post->id);

        return response()->json(['post' => $post->fresh()]);
    }

    public function publishPost(int $postId): JsonResponse
    {
        $post = SocialPost::with('account')->findOrFail($postId);
        $published = $this->publishingService->publish($post);

        $this->audit->log('social.post_published', 'SocialPost', $published->id, [
            'external_post_id' => $published->external_post_id,
        ]);

        return response()->json(['post' => $published]);
    }

    public function analytics(): JsonResponse
    {
        $snapshots = SocialAnalyticsSnapshot::latest('snapshot_date')->limit(50)->get();

        return response()->json([
            'summary' => [
                'reach' => (int) $snapshots->sum('reach'),
                'impressions' => (int) $snapshots->sum('impressions'),
                'engagement' => (int) $snapshots->sum('engagement'),
                'likes' => (int) $snapshots->sum('likes'),
                'comments' => (int) $snapshots->sum('comments'),
                'shares' => (int) $snapshots->sum('shares'),
                'video_views' => (int) $snapshots->sum('video_views'),
                'conversions' => (int) $snapshots->sum('conversions'),
            ],
            'snapshots' => $snapshots,
        ]);
    }
}
