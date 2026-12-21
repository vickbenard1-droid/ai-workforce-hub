<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SocialBrandProfile extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'business_description',
        'products_services',
        'target_audience',
        'brand_voice',
        'brand_colors',
        'competitors',
        'content_objectives',
        'posting_frequency',
        'restricted_topics',
        'brand_guidelines',
    ];

    protected function casts(): array
    {
        return [
            'products_services' => 'array',
            'brand_colors' => 'array',
            'competitors' => 'array',
            'content_objectives' => 'array',
            'restricted_topics' => 'array',
        ];
    }
}
