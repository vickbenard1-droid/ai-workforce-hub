<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Task extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'workflow_id',
        'agent_id',
        'created_by_user_id',
        'depends_on_task_id',
        'title',
        'description',
        'input_payload',
        'output_payload',
        'priority',
        'status',
        'requires_approval',
        'max_retries',
        'retry_count',
        'timeout_seconds',
        'started_at',
        'completed_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'input_payload' => 'array',
            'output_payload' => 'array',
            'requires_approval' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Task $task) {
            if (empty($task->uuid)) {
                $task->uuid = (string) Str::uuid();
            }
        });
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function dependency(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'depends_on_task_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(TaskStep::class)->orderBy('step_order');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(ExecutionRecord::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class);
    }
}
