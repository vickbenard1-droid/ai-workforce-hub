<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditWallet extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'balance', 'lifetime_credited', 'lifetime_debited'];

    public function transactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }
}
