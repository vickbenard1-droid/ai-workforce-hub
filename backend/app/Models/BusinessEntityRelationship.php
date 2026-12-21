<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessEntityRelationship extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'from_entity_id', 'to_entity_id',
        'relationship_type', 'source_document_id', 'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function fromEntity(): BelongsTo
    {
        return $this->belongsTo(BusinessEntity::class, 'from_entity_id');
    }

    public function toEntity(): BelongsTo
    {
        return $this->belongsTo(BusinessEntity::class, 'to_entity_id');
    }
}
