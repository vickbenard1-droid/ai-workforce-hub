<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ToolDefinition extends Model
{
    protected $fillable = [
        'tool_key',
        'name',
        'description',
        'category',
        'permission_level',
        'input_schema',
        'output_schema',
        'auth_config',
        'requires_approval',
        'timeout_seconds',
        'max_retries',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'input_schema' => 'array',
            'output_schema' => 'array',
            'auth_config' => 'array',
            'requires_approval' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }
}
