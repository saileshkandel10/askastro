<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Models\Payment;
use Illuminate\Support\Facades\Http;

/**
 * Khalti KPG-2 ePayment. Initiate returns pidx + payment_url (pidx stored
 * immediately); completion only via lookup status=Completed + amount match.
 */
class KhaltiProvider extends BaseProvider
{
    public function key(): string
    {
        return 'khalti';
    }

    public function configured(): bool
    {
        return $this->enabled() && (bool) $this->cfg('secret_key');
    }

    private function base(): string
    {
        return $this->production() ? 'https://khalti.com' : 'https://dev.khalti.com';
    }

    private function http()
    {
        return Http::timeout(20)->connectTimeout(5)->withHeaders([
            'Authorization' => 'Key '.$this->cfg('secret_key'),
            'Content-Type' => 'application/json',
        ]);
    }

    public function initiate(Payment $payment): array
    {
        $this->assertConfigured();
        $response = $this->http()->post($this->base().'/api/v2/epayment/initiate/', [
            'return_url' => $this->returnUrl(),
            'website_url' => url('/'),
            'amount' => $payment->amount_paisa, // paisa
            'purchase_order_id' => $payment->uuid,
            'purchase_order_name' => 'ASK ASTRO wallet recharge',
            'customer_info' => [
                'name' => $payment->user->name,
                'email' => $payment->user->email,
            ],
        ]);
        $body = $response->json() ?? [];
        if (! $response->successful() || empty($body['pidx']) || empty($body['payment_url'])) {
            throw new \RuntimeException('Khalti initiation failed: '.json_encode($this->redact(is_array($body) ? $body : [])));
        }

        return ['type' => 'redirect', 'url' => $body['payment_url'], 'method' => 'GET', 'fields' => [],
            'reference' => $body['pidx'], 'transaction_uuid' => $payment->uuid, 'raw' => ['pidx' => $body['pidx']]];
    }

    public function verifyReturn(Payment $payment, array $data): array
    {
        // Return params are never trusted; lookup by stored pidx decides.
        return $this->lookup($payment);
    }

    public function lookup(Payment $payment): array
    {
        $this->assertConfigured();
        if (! $payment->provider_reference) {
            return $this->result('pending');
        }
        $response = $this->http()->post($this->base().'/api/v2/epayment/lookup/', [
            'pidx' => $payment->provider_reference,
        ]);
        $body = $response->json() ?? [];
        // Khalti returns 400 with a status body for Expired / User canceled.
        $status = (string) ($body['status'] ?? '');
        $mapped = match ($status) {
            'Completed' => 'completed',
            'Pending', 'Initiated' => 'pending',
            'Expired' => 'expired',
            'User canceled' => 'cancelled',
            'Refunded', 'Partially Refunded' => 'refunded',
            default => $response->successful() ? 'pending' : 'failed',
        };
        $amount = isset($body['total_amount']) ? (int) $body['total_amount'] : null;

        return $this->result($mapped, $amount, $body['transaction_id'] ?? $payment->provider_reference, false, is_array($body) ? $body : []);
    }
}
