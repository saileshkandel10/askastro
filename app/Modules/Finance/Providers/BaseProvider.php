<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Contracts\PaymentProvider;
use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\ProviderConfig;

abstract class BaseProvider implements PaymentProvider
{
    public function __construct(protected readonly ProviderConfig $config) {}

    protected function cfg(string $field, mixed $default = null): mixed
    {
        return $this->config->get($this->key(), $field, $default);
    }

    protected function enabled(): bool
    {
        return $this->config->enabled($this->key());
    }

    protected function production(): bool
    {
        return $this->config->isProduction($this->key());
    }

    protected function assertConfigured(): void
    {
        if (! $this->configured()) {
            throw new ProviderNotConfiguredException($this->key());
        }
    }

    protected function returnUrl(): string
    {
        return url('/payments/return/'.$this->key());
    }

    protected function result(string $status, ?int $amountPaisa = null, ?string $reference = null, bool $signatureValid = false, array $raw = []): array
    {
        return [
            'status' => $status,
            'amount_paisa' => $amountPaisa,
            'reference' => $reference,
            'signature_valid' => $signatureValid,
            'raw' => $this->redact($raw),
        ];
    }

    /** Strip anything secret-looking before persisting provider payloads. */
    public function redact(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->redact($v);
            } elseif (preg_match('/secret|password|token|authorization|api[_-]?key/i', (string) $k)) {
                $data[$k] = '[redacted]';
            }
        }

        return $data;
    }

    public function refund(Payment $payment, int $amountPaisa, string $reason): array
    {
        throw new \RuntimeException("Provider [{$this->key()}] has no refund API; record a manual refund with a bank/provider reference.");
    }
}
