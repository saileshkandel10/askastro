<?php

namespace App\Modules\Finance\Contracts;

use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Finance\Models\Payment;

/**
 * Payment provider adapter. Implementations must never fabricate success:
 * completion requires signature verification AND/OR an authoritative
 * provider status lookup, as documented per provider in docs/PHASE_3.md.
 */
interface PaymentProvider
{
    public function key(): string;

    /** Enabled + credentials present (sandbox public merchants refused in production). */
    public function configured(): bool;

    /**
     * @return array{type:string, url:?string, method:string, fields:array, reference:?string, transaction_uuid:?string, raw:array}
     */
    public function initiate(Payment $payment): array;

    /**
     * Verify a browser return/callback. Signature first, then status API
     * where the provider offers one.
     *
     * @return array{status:string, amount_paisa:?int, reference:?string, signature_valid:bool, raw:array}
     */
    public function verifyReturn(Payment $payment, array $data): array;

    /** Authoritative server-to-server status lookup (reconciliation). */
    public function lookup(Payment $payment): array;

    /**
     * Provider refund where officially supported.
     *
     * @return array{reference:?string, raw:array}
     *
     * @throws ProviderNotConfiguredException|\RuntimeException when unsupported
     */
    public function refund(Payment $payment, int $amountPaisa, string $reason): array;
}
