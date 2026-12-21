<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CreditReservation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid', 'idempotency_key', 'tenant_id', 'credit_wallet_id',
        'reserved_amount', 'settled_amount', 'status', 'reason',
    ];

    protected static function booted(): void
    {
        static::creating(function (CreditReservation $r) {
            if (empty($r->uuid)) {
                $r->uuid = (string) Str::uuid();
            }
        });
    }
}
