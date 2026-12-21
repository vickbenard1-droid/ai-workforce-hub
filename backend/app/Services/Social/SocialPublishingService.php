<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SocialPublishingService
{
    public const SUPPORTED_PLATFORMS = ['instagram', 'facebook', 'tiktok', 'linkedin', 'youtube', 'x'];

    public const PLATFORM_CAPTION_LIMITS = [
        'x' => 280,
        'instagram' => 2200,
        'linkedin' => 3000,
        'facebook' => 63206,
        'tiktok' => 2200,
        'youtube' => 5000,
    ];

    public function validatePostForPlatform(SocialPost $post): void
    {
        if (! in_array($post->platform, self::SUPPORTED_PLATFORMS, true)) {
            throw new RuntimeException("Unsupported social platform [{$post->platform}].");
        }

        $maxLen = self::PLATFORM_CAPTION_LIMITS[$post->platform] ?? 2200;
        if (mb_strlen($post->caption) > $maxLen) {
            throw new RuntimeException("Caption exceeds {$post->platform} character limit ({$maxLen}).");
        }
    }

    /**
     * Publish an approved social post through the connected platform API.
     * NEVER claims success without explicit API confirmation.
     */
    public function publish(SocialPost $post): SocialPost
    {
        // Duplicate publishing protection
        if ($post->status === 'published' && ! empty($post->external_post_id)) {
            return $post;
        }

        if (! in_array($post->status, ['approved', 'scheduled'], true)) {
            throw new RuntimeException('Post must be approved or scheduled before publishing.');
        }

        $this->validatePostForPlatform($post);

        $account = $post->account;
        if (! $account || $account->status !== 'connected' || empty($account->encrypted_access_token)) {
            $post->update([
                'status' => 'failed',
                'error_message' => "No connected {$post->platform} account with valid OAuth token.",
                'retry_count' => $post->retry_count + 1,
            ]);
            throw new RuntimeException("No connected {$post->platform} account with valid OAuth token.");
        }

        $endpoint = $this->resolveEndpoint($post->platform, $account);
        $response = Http::withToken($account->encrypted_access_token)
            ->timeout(30)
            ->post($endpoint, [
                'text' => $post->caption,
                'hashtags' => $post->hashtags ?? [],
                'content_type' => $post->content_type,
                'media' => $post->media_assets ?? [],
            ]);

        if ($response->failed()) {
            $post->update([
                'status' => 'failed',
                'error_message' => "Platform API error ({$response->status()})",
                'retry_count' => $post->retry_count + 1,
            ]);
            throw new RuntimeException("Social platform [{$post->platform}] rejected publication (HTTP {$response->status()}).");
        }

        $externalId = $response->json('id') ?? $response->json('data.id');
        if (! $externalId) {
            $post->update([
                'status' => 'failed',
                'error_message' => 'Platform API did not return a confirmed post ID.',
            ]);
            throw new RuntimeException('Publication unconfirmed: platform API did not return a post ID.');
        }

        $post->update([
            'status' => 'published',
            'published_at' => now(),
            'external_post_id' => (string) $externalId,
            'error_message' => null,
        ]);

        return $post->fresh();
    }

    private function resolveEndpoint(string $platform, SocialAccount $account): string
    {
        $extId = $account->external_account_id ?: 'me';

        return match ($platform) {
            'instagram' => "https://graph.facebook.com/v21.0/{$extId}/media_publish",
            'facebook' => "https://graph.facebook.com/v21.0/{$extId}/feed",
            'tiktok' => 'https://open.tiktokapis.com/v2/post/publish/content/init/',
            'linkedin' => 'https://api.linkedin.com/v2/ugcPosts',
            'youtube' => 'https://www.googleapis.com/upload/youtube/v3/videos',
            'x' => 'https://api.twitter.com/2/tweets',
            default => throw new RuntimeException("No API endpoint configured for [{$platform}]."),
        };
    }
}
