<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Models\Payment;
use Illuminate\Support\Facades\Http;

/**
 * Configurable international provider: Stripe Checkout over plain HTTPS
 * (no SDK). Disabled until keys are configured. Completion via signed
 * webhook and/or session lookup — never the success redirect alone.
 */
class StripeProvider extends BaseProvider
{
    public function key(): string
    {
        return 'stripe';
    }

    public function configured(): bool
    {
        if (! $this->enabled() || ! $this->cfg('secret_key')) {
            return false;
        }
        $secret = (string) $this->cfg('secret_key');
        if ($this->production() && str_starts_with($secret, 'sk_test_')) {
            return false;
        }
        if (! $this->production() && str_starts_with($secret, 'sk_live_')) {
            return false;
        }

        return true;
    }

    private function http()
    {
        return Http::timeout(20)->connectTimeout(5)->withToken((string) $this->cfg('secret_key'))->asForm();
    }

    public function initiate(Payment $payment): array
    {
        $this->assertConfigured();
        $currency = strtolower((string) $this->cfg('currency', $payment->currency));
        $response = $this->http()->post('https://api.stripe.com/v1/checkout/sessions', [
            'mode' => 'payment',
            'success_url' => $this->returnUrl().'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $this->returnUrl().'?cancelled=1&payment='.$payment->uuid,
            'client_reference_id' => $payment->uuid,
            'customer_email' => $payment->user->email,
            'line_items' => [[
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => $payment->amount_paisa,
                    'product_data' => ['name' => 'ASK ASTRO wallet recharge'],
                ],
                'quantity' => 1,
            ]],
            'metadata' => ['payment_uuid' => $payment->uuid],
        ]);
        $body = $response->json() ?? [];
        if (! $response->successful() || empty($body['id']) || empty($body['url'])) {
            throw new \RuntimeException('Stripe checkout creation failed.');
        }

        return ['type' => 'redirect', 'url' => $body['url'], 'method' => 'GET', 'fields' => [],
            'reference' => $body['id'], 'transaction_uuid' => $payment->uuid, 'raw' => ['session_id' => $body['id']]];
    }

    public function verifyReturn(Payment $payment, array $data): array
    {
        // Final-audit fix: ?cancelled=1 is unauthenticated; only the
        // authoritative session lookup may decide the outcome.
        return $this->lookup($payment);
    }

    public function lookup(Payment $payment): array
    {
        $this->assertConfigured();
        if (! $payment->provider_reference) {
            return $this->result('pending');
        }
        $response = Http::timeout(20)->connectTimeout(5)->withToken((string) $this->cfg('secret_key'))
            ->get('https://api.stripe.com/v1/checkout/sessions/'.$payment->provider_reference);
        $body = $response->json() ?? [];
        $paid = ($body['payment_status'] ?? null) === 'paid';
        $expired = ($body['status'] ?? null) === 'expired';

        return $this->result(
            $paid ? 'completed' : ($expired ? 'expired' : 'pending'),
            isset($body['amount_total']) ? (int) $body['amount_total'] : null,
            $body['payment_intent'] ?? $payment->provider_reference,
            false,
            ['id' => $body['id'] ?? null, 'payment_status' => $body['payment_status'] ?? null, 'payment_intent' => $body['payment_intent'] ?? null],
        );
    }

    /** Verify Stripe-Signature header (t=...,v1=...) over the raw payload. */
    public function verifyWebhookSignature(string $payload, ?string $header, int $toleranceSeconds = 300): bool
    {
        $secret = (string) $this->cfg('webhook_secret', '');
        if ($secret === '' || ! $header) {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k][] = $v;
        }
        $timestamp = (int) ($parts['t'][0] ?? 0);
        if ($timestamp === 0 || abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($parts['v1'] ?? [] as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    public function refund(Payment $payment, int $amountPaisa, string $reason, ?string $idempotencyKey = null): array
    {
        $this->assertConfigured();
        $paymentIntent = $payment->metadata['stripe_payment_intent'] ?? null;
        if (! $paymentIntent) {
            $lookup = $this->lookup($payment);
            $paymentIntent = $lookup['raw']['payment_intent'] ?? null;
        }
        if (! $paymentIntent) {
            throw new \RuntimeException('Stripe payment_intent unknown; cannot refund via API.');
        }
        $http = $this->http();
        if ($idempotencyKey !== null) {
            // Provider-side dedupe: a retry after a lost response/commit
            // must not refund twice at Stripe (final audit).
            $http = $http->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }
        $response = $http->post('https://api.stripe.com/v1/refunds', [
            'payment_intent' => $paymentIntent,
            'amount' => $amountPaisa,
            'reason' => 'requested_by_customer',
            'metadata' => ['askastro_reason' => substr($reason, 0, 200)],
        ]);
        $body = $response->json() ?? [];
        if (! $response->successful() || ($body['status'] ?? null) === 'failed') {
            throw new \RuntimeException('Stripe refund failed.');
        }

        return ['reference' => $body['id'] ?? null, 'raw' => ['id' => $body['id'] ?? null, 'status' => $body['status'] ?? null]];
    }
}
