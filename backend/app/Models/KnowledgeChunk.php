<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeChunk extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'knowledge_document_id', 'knowledge_base_id', 'chunk_index',
        'section_label', 'content', 'token_count', 'embedding_provider',
        'embedding_model', 'embedding_vector', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'embedding_vector' => 'array',
            'metadata' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KnowledgeDocument::class, 'knowledge_document_id');
    }
}
