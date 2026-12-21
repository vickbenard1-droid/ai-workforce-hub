<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class BusinessProfile extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'company_name', 'industry', 'business_description',
        'products_services', 'target_customers', 'business_objectives',
        'departments', 'operating_policies', 'terminology', 'strategic_priorities',
    ];

    protected function casts(): array
    {
        return [
            'products_services' => 'array',
            'business_objectives' => 'array',
            'departments' => 'array',
            'operating_policies' => 'array',
            'terminology' => 'array',
            'strategic_priorities' => 'array',
        ];
    }
}
