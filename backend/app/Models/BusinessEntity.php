<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessEntity extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'source_document_id', 'entity_type', 'name', 'attributes'];

    protected function casts(): array
    {
        return ['attributes' => 'array'];
    }

    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(BusinessEntityRelationship::class, 'from_entity_id');
    }
}
