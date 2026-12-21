<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AgentEvaluation extends Model
{
    use BelongsToTenant;

    protected $fillable = ['uuid', 'tenant_id', 'agent_id', 'name', 'description', 'test_cases', 'status'];

    protected function casts(): array
    {
        return ['test_cases' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (AgentEvaluation $eval) {
            if (empty($eval->uuid)) {
                $eval->uuid = (string) Str::uuid();
            }
        });
    }

    public function runs(): HasMany
    {
        return $this->hasMany(EvaluationRun::class);
    }
}
