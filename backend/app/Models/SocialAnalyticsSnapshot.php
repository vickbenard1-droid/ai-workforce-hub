<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAnalyticsSnapshot extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'social_account_id',
        'social_post_id',
        'platform',
        'snapshot_date',
        'reach',
        'impressions',
        'engagement',
        'likes',
        'comments',
        'shares',
        'video_views',
        'followers',
        'ctr',
        'conversions',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'ctr' => 'decimal:3',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }
}
