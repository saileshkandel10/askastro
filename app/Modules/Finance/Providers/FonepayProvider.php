<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Support\Money;
use Illuminate\Support\Facades\Http;

/**
 * FonePay signed redirect. DV = HMAC-SHA512 hex over raw comma-joined
 * values. Return DV verified before anything is trusted; txnVerification
 * is called additionally when panel credentials + URL are configured
 * (issued at merchant onboarding). No public refund API.
 */
class FonepayProvider extends BaseProvider
{
    public function key(): string
    {
        return 'fonepay';
    }

    public function configured(): bool
    {
        if (! $this->enabled() || ! $this->cfg('pid') || ! $this->cfg('secret_key')) {
            return false;
        }
        if ($this->production() && $this->cfg('pid') === 'NBQM') {
            return false; // public dev merchant
        }

        return true;
    }

    public static function dv(array $values, string $secret): string
    {
        return strtoupper(hash_hmac('sha512', implode(',', $values), $secret));
    }

    public function initiate(Payment $payment): array
    {
        $this->assertConfigured();
        // PRN must be 3-25 chars and unique.
        $prn = 'AA'.$payment->id.substr(str_replace('-', '', $payment->uuid), 0, 16);
        $params = [
            'PID' => (string) $this->cfg('pid'),
            'MD' => 'P',
            'PRN' => $prn,
            'AMT' => Money::toDecimalString($payment->amount_paisa),
            'CRN' => $payment->currency,
            'DT' => now('Asia/Kathmandu')->format('m/d/Y'),
            'R1' => 'ASK ASTRO wallet recharge',
            'R2' => 'N/A',
            'RU' => $this->returnUrl(),
        ];
        $params['DV'] = self::dv(array_values($params), (string) $this->cfg('secret_key'));
        $base = $this->production()
            ? 'https://clientapi.fonepay.com/api/merchantRequest'
            : 'https://dev-clientapi.fonepay.com/api/merchantRequest';

        return ['type' => 'redirect', 'url' => $base.'?'.http_build_query($params), 'method' => 'GET',
            'fields' => $params, 'reference' => $prn, 'transaction_uuid' => $prn, 'raw' => ['PRN' => $prn]];
    }

    public function verifyReturn(Payment $payment, array $data): array
    {
        $this->assertConfigured();
        $fields = ['PRN', 'PID', 'PS', 'RC', 'UID', 'BC', 'INI', 'P_AMT', 'R_AMT'];
        $values = array_map(fn ($f) => (string) ($data[$f] ?? ''), $fields);
        $expected = self::dv($values, (string) $this->cfg('secret_key'));
        $signatureValid = isset($data['DV']) && hash_equals($expected, strtoupper((string) $data['DV']));
        if (! $signatureValid || ($data['PRN'] ?? null) !== $payment->transaction_uuid) {
            // Invalid signature must never mutate payment state (final audit).
            return $this->result('pending', null, $data['UID'] ?? null, false, ['error' => 'invalid signature']);
        }
        $success = ($data['PS'] ?? null) === 'true' && strtolower((string) ($data['RC'] ?? '')) === 'successful';
        $amount = isset($data['R_AMT']) && $data['R_AMT'] !== ''
            ? Money::fromDecimalString((string) $data['R_AMT'])
            : (isset($data['P_AMT']) ? Money::fromDecimalString((string) $data['P_AMT']) : null);

        if ($success && $this->cfg('username') && $this->cfg('password') && $this->cfg('verification_url')) {
            $verified = $this->txnVerification($payment);
            if ($verified['status'] !== 'completed') {
                return $verified;
            }
        }

        return $this->result($success ? 'completed' : 'failed', $amount, $data['UID'] ?? null, true, $data);
    }

    public function lookup(Payment $payment): array
    {
        $this->assertConfigured();
        if ($this->cfg('username') && $this->cfg('password') && $this->cfg('verification_url')) {
            return $this->txnVerification($payment);
        }

        // No public status API without panel credentials; reconciliation
        // leaves the payment pending rather than guessing.
        return $this->result('pending', null, $payment->transaction_uuid, false, ['note' => 'txnVerification not configured']);
    }

    private function txnVerification(Payment $payment): array
    {
        $body = json_encode(['prn' => $payment->transaction_uuid, 'pid' => (string) $this->cfg('pid')]);
        $authMessage = implode(',', [
            (string) $this->cfg('username'), (string) $this->cfg('password'),
            'POST', 'application/json',
            '/merchant/merchantDetailsForThirdParty/txnVerification', $body,
        ]);
        $response = Http::timeout(20)->connectTimeout(5)
            ->withBasicAuth((string) $this->cfg('username'), (string) $this->cfg('password'))
            ->withHeaders(['auth' => hash_hmac('sha512', $authMessage, (string) $this->cfg('secret_key')), 'Content-Type' => 'application/json'])
            ->withBody($body, 'application/json')
            ->post((string) $this->cfg('verification_url'));
        $data = $response->json() ?? [];
        $status = strtolower((string) ($data['status'] ?? $data['paymentStatus'] ?? ''));
        $mapped = in_array($status, ['success', 'successful', 'completed', 'true'], true) ? 'completed' : 'pending';
        $amount = isset($data['amount']) ? Money::fromDecimalString((string) $data['amount']) : $payment->amount_paisa;

        return $this->result($mapped, $amount, $data['uid'] ?? $payment->transaction_uuid, true, is_array($data) ? $data : []);
    }
}
