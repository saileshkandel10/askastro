<?php

namespace App\Modules\Finance\Providers;

use App\Modules\Finance\Models\Payment;
use Illuminate\Support\Facades\Http;

/**
 * connectIPS (NCHL) merchant gateway. Form POST with RSA-SHA256 TOKEN
 * signature from the creditor .pfx/.pem private key (server file only,
 * never stored in DB). Redirect carries only TXNID; validatetxn decides.
 * No webhooks, no refunds, no public sandbox (bank enrolment required).
 */
class ConnectIpsProvider extends BaseProvider
{
    public function key(): string
    {
        return 'connectips';
    }

    public function configured(): bool
    {
        return $this->enabled()
            && $this->cfg('merchant_id') && $this->cfg('app_id') && $this->cfg('app_password')
            && $this->privateKey() !== null;
    }

    private function privateKey(): mixed
    {
        $path = (string) (config('finance.providers.connectips.private_key_path') ?: $this->cfg('private_key_path', ''));
        if ($path === '' || ! is_file($path)) {
            return null;
        }
        $contents = file_get_contents($path);
        $password = (string) (config('finance.providers.connectips.private_key_password') ?: $this->cfg('private_key_password', ''));
        if (str_ends_with(strtolower($path), '.pfx') || str_ends_with(strtolower($path), '.p12')) {
            $certs = [];
            if (! openssl_pkcs12_read($contents, $certs, $password)) {
                return null;
            }

            return openssl_pkey_get_private($certs['pkey']);
        }

        return openssl_pkey_get_private($contents, $password ?: null);
    }

    public static function tokenMessage(array $f): string
    {
        return implode(',', [
            'MERCHANTID='.$f['MERCHANTID'], 'APPID='.$f['APPID'], 'APPNAME='.$f['APPNAME'],
            'TXNID='.$f['TXNID'], 'TXNDATE='.$f['TXNDATE'], 'TXNCRNCY='.$f['TXNCRNCY'],
            'TXNAMT='.$f['TXNAMT'], 'REFERENCEID='.$f['REFERENCEID'],
            'REMARKS='.$f['REMARKS'], 'PARTICULARS='.$f['PARTICULARS'], 'TOKEN=TOKEN',
        ]);
    }

    public function initiate(Payment $payment): array
    {
        $this->assertConfigured();
        $txnId = substr('AA'.$payment->id.str_replace('-', '', $payment->uuid), 0, 20);
        $fields = [
            'MERCHANTID' => (string) $this->cfg('merchant_id'),
            'APPID' => (string) $this->cfg('app_id'),
            'APPNAME' => (string) $this->cfg('app_name', 'ASK ASTRO'),
            'TXNID' => $txnId,
            'TXNDATE' => now('Asia/Kathmandu')->format('d-m-Y'),
            'TXNCRNCY' => $payment->currency,
            'TXNAMT' => (string) $payment->amount_paisa, // paisa
            'REFERENCEID' => $payment->uuid,
            'REMARKS' => 'Wallet recharge',
            'PARTICULARS' => 'ASK ASTRO',
        ];
        $signature = '';
        if (! openssl_sign(self::tokenMessage($fields), $signature, $this->privateKey(), OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('connectIPS TOKEN signing failed.');
        }
        $fields['TOKEN'] = base64_encode($signature);
        $host = $this->production() ? 'login.connectips.com' : 'uat.connectips.com';

        return ['type' => 'form', 'url' => "https://{$host}/connectipswebgw/loginpage", 'method' => 'POST',
            'fields' => $fields, 'reference' => $txnId, 'transaction_uuid' => $txnId, 'raw' => ['TXNID' => $txnId]];
    }

    public function verifyReturn(Payment $payment, array $data): array
    {
        // Redirect only carries TXNID and proves nothing; validate server-side.
        return $this->lookup($payment);
    }

    public function lookup(Payment $payment): array
    {
        $this->assertConfigured();
        $host = $this->production() ? 'login.connectips.com' : 'uat.connectips.com';
        $response = Http::timeout(20)->connectTimeout(5)
            ->withBasicAuth((string) $this->cfg('app_id'), (string) $this->cfg('app_password'))
            ->post("https://{$host}/connectipswebws/api/creditor/validatetxn", [
                'merchantId' => (string) $this->cfg('merchant_id'),
                'appId' => (string) $this->cfg('app_id'),
                'referenceId' => $payment->transaction_uuid,
                'txnAmt' => $payment->amount_paisa,
            ]);
        $body = $response->json() ?? [];
        $status = strtoupper((string) ($body['status'] ?? ''));
        $mapped = match ($status) {
            'SUCCESS' => 'completed',
            'FAILED', 'FAILURE', 'ERROR' => 'failed',
            default => 'pending',
        };
        $amount = isset($body['txnAmt']) ? (int) $body['txnAmt'] : null;

        return $this->result($mapped, $amount, $body['txnId'] ?? $payment->transaction_uuid, false, is_array($body) ? $body : []);
    }
}
