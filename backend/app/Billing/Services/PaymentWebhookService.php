<?php

namespace App\Billing\Services;

use App\Models\PaymentTransaction;
use App\Models\PaymentWebhookEvent;
use RuntimeException;

class PaymentWebhookService
{
    public function verifyPaystackSignature(string $rawBody, string $signature, string $secret): bool
    {
        return hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature);
    }

    public function verifyStripeSignature(string $rawBody, string $signature, string $secret): bool
    {
        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    public function processWebhook(string $gateway, string $eventId, string $eventType, array $payload, bool $signatureValid): PaymentWebhookEvent
    {
        if (! $signatureValid) {
            throw new RuntimeException("Invalid {$gateway} webhook signature.");
        }

        // Replay protection via unique event_id
        $existing = PaymentWebhookEvent::where('event_id', $eventId)->first();
        if ($existing) {
            return $existing;
        }

        $event = PaymentWebhookEvent::create([
            'gateway' => $gateway,
            'event_id' => $eventId,
            'event_type' => $eventType,
            'signature_valid' => true,
            'status' => 'processed',
            'payload' => $payload,
            'processed_at' => now(),
        ]);

        // Update matching payment transaction server-side if reference matches
        $reference = $payload['data']['reference'] ?? $payload['data']['object']['id'] ?? null;
        if ($reference) {
            $tx = PaymentTransaction::withoutGlobalScope('tenant')->where('gateway_reference', $reference)->first();
            if ($tx) {
                if (in_array($eventType, ['charge.success', 'invoice.payment_succeeded', 'checkout.session.completed'], true)) {
                    $tx->update(['status' => 'succeeded', 'verified_at' => now()]);
                } elseif (in_array($eventType, ['charge.failed', 'invoice.payment_failed'], true)) {
                    $tx->update(['status' => 'failed']);
                }
            }
        }

        return $event;
    }
}
