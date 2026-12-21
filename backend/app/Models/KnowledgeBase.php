<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class KnowledgeBase extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid', 'tenant_id', 'name', 'department', 'description',
        'classification', 'allowed_agent_ids', 'status',
    ];

    protected function casts(): array
    {
        return ['allowed_agent_ids' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (KnowledgeBase $kb) {
            if (empty($kb->uuid)) {
                $kb->uuid = (string) Str::uuid();
            }
        });
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class);
    }
}
