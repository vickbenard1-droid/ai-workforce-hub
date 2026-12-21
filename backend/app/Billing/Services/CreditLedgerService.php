<?php

namespace App\Billing\Services;

use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreditLedgerService
{
    public function reserve(int $tenantId, int $amount, string $reason, ?string $idempotencyKey = null): CreditReservation
    {
        if ($amount <= 0) {
            throw new RuntimeException('Reservation amount must be positive.');
        }

        return DB::transaction(function () use ($tenantId, $amount, $reason, $idempotencyKey) {
            if ($idempotencyKey) {
                $existing = CreditReservation::withoutGlobalScope('tenant')->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $wallet = CreditWallet::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($wallet->balance < $amount) {
                throw new RuntimeException("Insufficient credits: requested {$amount}, available {$wallet->balance}.");
            }

            $wallet->balance -= $amount;
            $wallet->save();

            return CreditReservation::create([
                'idempotency_key' => $idempotencyKey,
                'tenant_id' => $tenantId,
                'credit_wallet_id' => $wallet->id,
                'reserved_amount' => $amount,
                'settled_amount' => 0,
                'status' => 'reserved',
                'reason' => $reason,
            ]);
        });
    }

    public function settle(CreditReservation $reservation, int $actualAmount, ?int $userId = null): CreditReservation
    {
        return DB::transaction(function () use ($reservation, $actualAmount, $userId) {
            $locked = CreditReservation::withoutGlobalScope('tenant')->where('id', $reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'reserved') {
                return $locked;
            }

            $wallet = CreditWallet::withoutGlobalScope('tenant')->where('id', $locked->credit_wallet_id)->lockForUpdate()->firstOrFail();
            $charge = min($actualAmount, $locked->reserved_amount);
            $refund = $locked->reserved_amount - $charge;

            if ($refund > 0) {
                $wallet->balance += $refund;
            }
            $wallet->lifetime_debited += $charge;
            $wallet->save();

            CreditTransaction::create([
                'tenant_id' => $locked->tenant_id,
                'credit_wallet_id' => $wallet->id,
                'user_id' => $userId,
                'type' => 'usage',
                'amount' => -$charge,
                'balance_after' => $wallet->balance,
                'reference_type' => 'CreditReservation',
                'reference_id' => $locked->id,
                'idempotency_key' => $locked->idempotency_key ? "settle_{$locked->idempotency_key}" : null,
                'description' => "Settled reservation: {$locked->reason}",
            ]);

            $locked->update(['settled_amount' => $charge, 'status' => 'settled']);

            return $locked->fresh();
        });
    }

    public function release(CreditReservation $reservation): CreditReservation
    {
        return DB::transaction(function () use ($reservation) {
            $locked = CreditReservation::withoutGlobalScope('tenant')->where('id', $reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'reserved') {
                return $locked;
            }

            $wallet = CreditWallet::withoutGlobalScope('tenant')->where('id', $locked->credit_wallet_id)->lockForUpdate()->firstOrFail();
            $wallet->balance += $locked->reserved_amount;
            $wallet->save();

            $locked->update(['status' => 'released']);
            return $locked->fresh();
        });
    }

    public function credit(int $tenantId, int $amount, string $type, string $description, ?int $userId = null, ?string $idempotencyKey = null): CreditWallet
    {
        return DB::transaction(function () use ($tenantId, $amount, $type, $description, $userId, $idempotencyKey) {
            $wallet = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey && CreditTransaction::withoutGlobalScope('tenant')->where('idempotency_key', $idempotencyKey)->exists()) {
                return $wallet;
            }

            $wallet->balance += $amount;
            $wallet->lifetime_credited += $amount;
            $wallet->save();

            CreditTransaction::create([
                'tenant_id' => $tenantId,
                'credit_wallet_id' => $wallet->id,
                'user_id' => $userId,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'idempotency_key' => $idempotencyKey,
                'description' => $description,
            ]);

            return $wallet->fresh();
        });
    }
}
