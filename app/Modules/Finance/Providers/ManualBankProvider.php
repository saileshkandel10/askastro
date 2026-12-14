<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Models\Payment;

/**
 * Manual bank transfer: user submits reference + proof, an admin verifies
 * against the bank statement, and only then is the wallet credited.
 */
class ManualBankProvider extends BaseProvider
{
    public function key(): string
    {
        return 'manual';
    }

    public function configured(): bool
    {
        return $this->enabled();
    }

    public function initiate(Payment $payment): array
    {
        $this->assertConfigured();

        return ['type' => 'manual', 'url' => null, 'method' => 'POST', 'fields' => [
            'bank_name' => (string) $this->cfg('bank_name', ''),
            'account_name' => (string) $this->cfg('account_name', ''),
            'account_number' => (string) $this->cfg('account_number', ''),
            'instructions' => (string) $this->cfg('instructions', ''),
            'reference' => 'AA-'.$payment->id,
        ], 'reference' => 'AA-'.$payment->id, 'transaction_uuid' => $payment->uuid, 'raw' => []];
    }

    public function verifyReturn(Payment $payment, array $data): array
    {
        return $this->result('pending', null, $payment->manual_reference, false, ['note' => 'awaiting admin verification']);
    }

    public function lookup(Payment $payment): array
    {
        return $this->result('pending', null, $payment->manual_reference, false, ['note' => 'awaiting admin verification']);
    }
}
