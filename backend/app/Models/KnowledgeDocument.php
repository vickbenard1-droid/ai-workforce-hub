<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class KnowledgeDocument extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'knowledge_base_id',
        'uploaded_by_user_id',
        'title',
        'source_type',
        'category',
        'classification',
        'allowed_agent_ids',
        'file_name',
        'mime_type',
        'file_size_bytes',
        'storage_path',
        'content_excerpt',
        'status',
        'version',
        'processing_error',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'allowed_agent_ids' => 'array',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (KnowledgeDocument $doc) {
            if (empty($doc->uuid)) {
                $doc->uuid = (string) Str::uuid();
            }
        });
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
