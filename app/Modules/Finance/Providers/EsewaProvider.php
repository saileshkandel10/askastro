<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Support\Money;
use Illuminate\Support\Facades\Http;

/**
 * eSewa ePay v2. Signed form POST; success redirect carries base64 JSON
 * whose signature is verified, then the authoritative status API decides.
 * Wallet is NEVER credited from the redirect alone.
 */
class EsewaProvider extends BaseProvider
{
    public function key(): string
    {
        return 'esewa';
    }

    public function configured(): bool
    {
        if (! $this->enabled() || ! $this->cfg('product_code') || ! $this->cfg('secret_key')) {
            return false;
        }
        // Public sandbox merchant must never run in production mode.
        if ($this->production() && $this->cfg('product_code') === 'EPAYTEST') {
            return false;
        }

        return true;
    }

    public static function sign(array $fields, array $names, string $secret): string
    {
        $message = implode(',', array_map(fn ($n) => $n.'='.($fields[$n] ?? ''), $names));

        return base64_encode(hash_hmac('sha256', $message, $secret, true));
    }

    public function initiate(Payment $payment): array
    {
        $this->assertConfigured();
        $amount = Money::toDecimalString($payment->amount_paisa);
        $fields = [
            'amount' => $amount,
            'tax_amount' => '0',
            'total_amount' => $amount,
            'transaction_uuid' => $payment->uuid,
            'product_code' => (string) $this->cfg('product_code'),
            'product_service_charge' => '0',
            'product_delivery_charge' => '0',
            'success_url' => $this->returnUrl(),
            'failure_url' => $this->returnUrl().'?failed=1&payment='.$payment->uuid,
            'signed_field_names' => 'total_amount,transaction_uuid,product_code',
        ];
        $fields['signature'] = self::sign($fields, ['total_amount', 'transaction_uuid', 'product_code'], (string) $this->cfg('secret_key'));

        $url = $this->production()
            ? 'https://epay.esewa.com.np/api/epay/main/v2/form'
            : 'https://rc-epay.esewa.com.np/api/epay/main/v2/form';

        return ['type' => 'form', 'url' => $url, 'method' => 'POST', 'fields' => $fields,
            'reference' => null, 'transaction_uuid' => $payment->uuid, 'raw' => ['product_code' => $fields['product_code']]];
    }

    public function verifyReturn(Payment $payment, array $data): array
    {
        $this->assertConfigured();
        if (! empty($data['failed'])) {
            // Final-audit fix: the failure redirect is unauthenticated;
            // anyone knowing the payment uuid could mark it failed.
            // Leave pending — status lookup/expiry decides.
            return $this->result('pending', null, null, false, ['note' => 'unauthenticated failure redirect ignored']);
        }
        $decoded = json_decode(base64_decode((string) ($data['data'] ?? ''), true) ?: '', true);
        if (! is_array($decoded)) {
            return $this->result('pending', null, null, false, ['error' => 'undecodable return payload']);
        }
        $names = array_filter(array_map('trim', explode(',', (string) ($decoded['signed_field_names'] ?? ''))));
        $expected = self::sign($decoded, $names, (string) $this->cfg('secret_key'));
        $signatureValid = isset($decoded['signature']) && hash_equals($expected, (string) $decoded['signature']);
        if (! $signatureValid
            || ($decoded['transaction_uuid'] ?? null) !== $payment->uuid
            || ($decoded['product_code'] ?? null) !== (string) $this->cfg('product_code')) {
            // Invalid signature must never mutate payment state.
            return $this->result('pending', null, $decoded['transaction_code'] ?? null, false, ['error' => 'invalid signature']);
        }

        // Signature ok — authoritative status API still decides completion.
        $lookup = $this->lookup($payment);
        $lookup['signature_valid'] = true;
        $lookup['reference'] = $decoded['transaction_code'] ?? $lookup['reference'];

        return $lookup;
    }

    public function lookup(Payment $payment): array
    {
        $this->assertConfigured();
        $base = $this->production() ? 'https://esewa.com.np' : 'https://rc.esewa.com.np';
        $response = Http::timeout(20)->connectTimeout(5)->retry(2, 200, throw: false)->get($base.'/api/epay/transaction/status/', [
            'product_code' => (string) $this->cfg('product_code'),
            'total_amount' => Money::toDecimalString($payment->amount_paisa),
            'transaction_uuid' => $payment->uuid,
        ]);
        $body = $response->json() ?? [];
        $status = strtoupper((string) ($body['status'] ?? ''));
        $mapped = match ($status) {
            'COMPLETE' => 'completed',
            'PENDING', 'AMBIGUOUS' => 'pending',
            'CANCELED', 'CANCELLED' => 'cancelled',
            'NOT_FOUND' => 'pending',
            default => 'failed',
        };
        $amount = isset($body['total_amount']) ? Money::fromDecimalString((string) $body['total_amount']) : null;

        return $this->result($mapped, $amount, $body['ref_id'] ?? null, false, is_array($body) ? $body : []);
    }
}
