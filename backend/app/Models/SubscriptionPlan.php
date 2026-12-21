<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'monthly_price',
        'annual_price',
        'currency',
        'monthly_credits',
        'max_agents',
        'max_team_members',
        'allow_byok',
        'allow_custom_agents',
        'features',
        'stripe_monthly_price_id',
        'stripe_annual_price_id',
        'paystack_monthly_plan_code',
        'paystack_annual_plan_code',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'annual_price' => 'decimal:2',
            'allow_byok' => 'boolean',
            'allow_custom_agents' => 'boolean',
            'features' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
