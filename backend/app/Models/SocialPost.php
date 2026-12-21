<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SocialPost extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'tenant_id',
        'social_account_id',
        'agent_id',
        'created_by_user_id',
        'platform',
        'content_type',
        'campaign_name',
        'title',
        'caption',
        'hashtags',
        'media_assets',
        'call_to_action',
        'status',
        'scheduled_at',
        'published_at',
        'external_post_id',
        'error_message',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'media_assets' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SocialPost $post) {
            if (empty($post->uuid)) {
                $post->uuid = (string) Str::uuid();
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
