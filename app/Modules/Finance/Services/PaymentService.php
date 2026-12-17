<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Events\PaymentCompleted;
use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentRefund;
use App\Modules\Finance\Models\PaymentWebhook;
use App\Modules\Finance\Notifications\FinanceNotification;
use App\Modules\Finance\Providers\BaseProvider;
use App\Modules\Finance\Providers\StripeProvider;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Payment lifecycle. Wallet credit happens exactly once, only after
 * provider verification (signature + status lookup / signed webhook /
 * admin manual verification) — never from a frontend redirect alone.
 */
class PaymentService
{
    public function __construct(
        private readonly ProviderManager $providers,
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Create (or return existing, by idempotency key) a payment and
     * initiate it with the provider.
     *
     * @return array{payment:Payment, initiation:array}
     */
    public function initiate(User $user, string $providerKey, ?int $amountPaisa, ?int $coinPackageId, string $idempotencyKey, string $currency = 'NPR'): array
    {
        $provider = $this->providers->provider($providerKey);
        if (! $provider->configured()) {
            throw new ProviderNotConfiguredException($providerKey);
        }

        if ($existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first()) {
            if ($existing->user_id !== $user->id) {
                throw new InvalidArgumentException('Idempotency key already used.');
            }

            return ['payment' => $existing, 'initiation' => $existing->metadata['initiation'] ?? ['type' => 'redirect', 'url' => null, 'method' => 'GET', 'fields' => []]];
        }

        $package = null;
        $purpose = 'wallet_recharge';
        if ($coinPackageId !== null) {
            $package = CoinPackage::query()->where('is_active', true)->findOrFail($coinPackageId);
            $amountPaisa = $package->price_paisa; // server-priced, never client amount
            $currency = $package->currency;
            $purpose = 'coin_package';
        } else {
            $min = (int) $this->settings->get('finance.min_recharge_paisa', 1000);
            $max = (int) $this->settings->get('finance.max_recharge_paisa', 10000000);
            if ($amountPaisa === null || $amountPaisa < $min || $amountPaisa > $max) {
                throw new InvalidArgumentException("Recharge amount must be between {$min} and {$max} paisa.");
            }
        }

        $wallet = $this->wallets->customerWallet($user, $currency);
        $payment = Payment::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'provider' => $providerKey,
            'purpose' => $purpose,
            'coin_package_id' => $package?->id,
            'amount_paisa' => $amountPaisa,
            'currency' => $currency,
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey,
            'expires_at' => now()->addMinutes((int) $this->settings->get('finance.payment_expiry_minutes', 30)),
        ]);

        try {
            $initiation = $provider->initiate($payment);
        } catch (\Throwable $e) {
            $payment->update(['status' => 'failed', 'failure_reason' => $e->getMessage()]);
            throw $e;
        }

        $payment->update([
            'status' => $providerKey === 'manual' ? 'pending' : 'processing',
            'provider_reference' => $initiation['reference'] ?? null,
            'transaction_uuid' => $initiation['transaction_uuid'] ?? $payment->uuid,
            'request_payload' => $provider instanceof BaseProvider
                ? $provider->redact($initiation['fields'] ?? [])
                : ($initiation['fields'] ?? []),
            'metadata' => array_merge($payment->metadata ?? [], ['initiation' => [
                'type' => $initiation['type'], 'url' => $initiation['url'], 'method' => $initiation['method'],
                'fields' => $initiation['fields'] ?? [],
            ]]),
        ]);

        return ['payment' => $payment->fresh(), 'initiation' => $initiation];
    }

    /**
     * Initiate a gateway payment for an AstroShop order (Phase 8). The
     * amount is the server-computed order total; on verified completion
     * the wallet is credited as usual and PaymentCompleted lets the
     * shop settle the order from the wallet — never simulated success.
     * Idempotent per key: a repeat returns the existing initiation.
     *
     * @return array{payment:Payment, initiation:array}
     */
    public function initiateForShopOrder(User $user, string $providerKey, int $amountPaisa, string $idempotencyKey, string $shopOrderUuid): array
    {
        $provider = $this->providers->provider($providerKey);
        if (! $provider->configured()) {
            throw new ProviderNotConfiguredException($providerKey);
        }
        if ($amountPaisa <= 0) {
            throw new InvalidArgumentException('Order amount must be positive.');
        }

        if ($existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first()) {
            if ($existing->user_id !== $user->id) {
                throw new InvalidArgumentException('Idempotency key already used.');
            }
            if (! in_array($existing->status, ['failed', 'expired', 'cancelled'], true)) {
                return ['payment' => $existing, 'initiation' => $existing->metadata['initiation'] ?? ['type' => 'redirect', 'url' => null, 'method' => 'GET', 'fields' => []]];
            }
            // Final-audit fix: the shop key is server-fixed per order, so a
            // terminal (expired/failed) attempt must not block paying the
            // order forever — mint a fresh attempt under a suffixed key.
            $attempt = Payment::query()->where('idempotency_key', 'like', $idempotencyKey.':retry:%')->count() + 1;
            $idempotencyKey = $idempotencyKey.':retry:'.$attempt;
        }

        $wallet = $this->wallets->customerWallet($user, 'NPR');
        $payment = Payment::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'provider' => $providerKey,
            'purpose' => 'shop_order',
            'amount_paisa' => $amountPaisa,
            'currency' => 'NPR',
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey,
            'expires_at' => now()->addMinutes((int) $this->settings->get('shop.reservation_minutes', 60)),
            'metadata' => ['shop_order_uuid' => $shopOrderUuid],
        ]);

        try {
            $initiation = $provider->initiate($payment);
        } catch (\Throwable $e) {
            $payment->update(['status' => 'failed', 'failure_reason' => $e->getMessage()]);
            throw $e;
        }

        $payment->update([
            'status' => $providerKey === 'manual' ? 'pending' : 'processing',
            'provider_reference' => $initiation['reference'] ?? null,
            'transaction_uuid' => $initiation['transaction_uuid'] ?? $payment->uuid,
            'request_payload' => $provider instanceof BaseProvider
                ? $provider->redact($initiation['fields'] ?? [])
                : ($initiation['fields'] ?? []),
            'metadata' => array_merge($payment->metadata ?? [], ['initiation' => [
                'type' => $initiation['type'], 'url' => $initiation['url'], 'method' => $initiation['method'],
                'fields' => $initiation['fields'] ?? [],
            ]]),
        ]);

        return ['payment' => $payment->fresh(), 'initiation' => $initiation];
    }

    /** Locate payment for a provider return callback. */
    public function findForReturn(string $providerKey, array $data): ?Payment
    {
        $candidates = array_filter([
            $data['payment'] ?? null,
            $data['purchase_order_id'] ?? null,
            $data['session_id'] ?? null,
            $data['pidx'] ?? null,
            $data['PRN'] ?? null,
            $data['TXNID'] ?? null,
        ]);
        if (isset($data['data'])) {
            $decoded = json_decode(base64_decode((string) $data['data'], true) ?: '', true);
            if (is_array($decoded) && isset($decoded['transaction_uuid'])) {
                $candidates[] = $decoded['transaction_uuid'];
            }
        }
        foreach ($candidates as $candidate) {
            $payment = Payment::query()->where('provider', $providerKey)
                ->where(fn ($q) => $q->where('uuid', $candidate)
                    ->orWhere('provider_reference', $candidate)
                    ->orWhere('transaction_uuid', $candidate))
                ->first();
            if ($payment) {
                return $payment;
            }
        }

        return null;
    }

    /** Handle provider browser return: verify, then complete/fail exactly once. */
    public function handleReturn(string $providerKey, array $data): Payment
    {
        $payment = $this->findForReturn($providerKey, $data);
        if ($payment === null) {
            throw new InvalidArgumentException('Payment not found for return callback.');
        }
        if (in_array($payment->status, ['completed', 'refunded', 'partially_refunded'], true)) {
            return $payment; // duplicate callback: already credited once
        }
        $verification = $this->providers->provider($providerKey)->verifyReturn($payment, $data);

        return $this->applyVerification($payment, $verification);
    }

    /** Apply a verification result. Amount must match the server-side payment. */
    public function applyVerification(Payment $payment, array $verification): Payment
    {
        return DB::transaction(function () use ($payment, $verification) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (in_array($locked->status, ['completed', 'refunded', 'partially_refunded'], true)) {
                return $locked;
            }
            $locked->response_payload = $verification['raw'] ?? [];
            if (! empty($verification['reference']) && $locked->provider !== 'khalti') {
                $locked->provider_reference = $verification['reference'];
            }
            if (isset($verification['raw']['payment_intent'])) {
                $locked->metadata = array_merge($locked->metadata ?? [], ['stripe_payment_intent' => $verification['raw']['payment_intent']]);
            }

            switch ($verification['status']) {
                case 'completed':
                    if (($verification['amount_paisa'] ?? null) !== null
                        && (int) $verification['amount_paisa'] !== $locked->amount_paisa) {
                        $locked->status = 'failed';
                        $locked->failure_reason = 'Amount mismatch: provider reported '.(int) $verification['amount_paisa'].' paisa.';
                        $locked->save();
                        $this->audit->log('finance.payment.amount_mismatch', $locked, null, ['reported' => $verification['amount_paisa']]);

                        return $locked;
                    }
                    $locked->status = 'completed';
                    $locked->verified_at = now();
                    $locked->completed_at = now();
                    $locked->save();

                    if ($locked->purpose === 'coin_package' && $locked->coin_package_id) {
                        $this->wallets->creditCoinPackage($locked, CoinPackage::findOrFail($locked->coin_package_id));
                    } else {
                        $this->wallets->creditRecharge($locked);
                    }
                    $this->issueInvoice($locked);
                    $locked->user->notify(new FinanceNotification('wallet_recharged', $locked->amount_paisa, $locked->currency));
                    // Domain listeners (AstroShop gateway orders) settle
                    // against the just-credited wallet. Fired inside the
                    // transaction; a listener failure rolls back credit.
                    PaymentCompleted::dispatch($locked);
                    break;
                case 'failed':
                case 'cancelled':
                    $locked->status = $verification['status'] === 'cancelled' ? 'cancelled' : 'failed';
                    $locked->failure_reason = $verification['raw']['error'] ?? 'Provider reported '.$verification['status'];
                    $locked->save();
                    $locked->user->notify(new FinanceNotification('payment_failed', $locked->amount_paisa, $locked->currency));
                    break;
                case 'expired':
                    $locked->status = 'expired';
                    $locked->save();
                    break;
                default: // pending: leave as-is
                    $locked->save();
            }

            return $locked->fresh();
        });
    }

    /** Signed webhook receiver (Stripe; generic duplicate protection for all). */
    public function handleWebhook(string $providerKey, Request $request): array
    {
        $payload = $request->getContent();
        $decoded = json_decode($payload, true) ?: [];
        $eventId = (string) ($decoded['id'] ?? hash('sha256', $payload));
        $eventType = $decoded['type'] ?? null;

        $signatureValid = false;
        if ($providerKey === 'stripe') {
            $provider = $this->providers->provider('stripe');
            $signatureValid = $provider instanceof StripeProvider
                && $provider->verifyWebhookSignature($payload, $request->header('Stripe-Signature'));
        }

        // Final-audit fix: an invalid-signature delivery must not poison
        // the event id — previously it was stored as processed, so the
        // genuine signed retry was discarded as a duplicate and the
        // payment never credited. Only valid deliveries are recorded as
        // processed; a later valid delivery for the same event processes.
        if (! $signatureValid) {
            PaymentWebhook::query()->firstOrCreate(
                ['provider' => $providerKey, 'event_id' => $eventId],
                ['event_type' => $eventType, 'signature_valid' => false, 'payload' => $decoded,
                    'processing_result' => 'invalid_signature'],
            );

            return ['duplicate' => false, 'invalid_signature' => true,
                'webhook' => PaymentWebhook::query()->where('provider', $providerKey)->where('event_id', $eventId)->first()];
        }

        try {
            $webhook = PaymentWebhook::query()->firstOrCreate(
                ['provider' => $providerKey, 'event_id' => $eventId],
                ['event_type' => $eventType, 'signature_valid' => true, 'payload' => $decoded],
            );
        } catch (\Illuminate\Database\QueryException) {
            // Concurrent duplicate delivery won the unique-index race.
            $webhook = PaymentWebhook::query()->where('provider', $providerKey)
                ->where('event_id', $eventId)->firstOrFail();
        }
        if ($webhook->processed_at !== null) {
            return ['duplicate' => true, 'webhook' => $webhook];
        }
        if (! $webhook->signature_valid) {
            // Earlier invalid delivery poisoned the row; this valid
            // delivery supersedes it.
            $webhook->update(['signature_valid' => true, 'payload' => $decoded, 'processing_result' => null]);
        }

        $result = 'ignored';
        if ($providerKey === 'stripe' && $eventType === 'checkout.session.completed') {
            $session = $decoded['data']['object'] ?? [];
            $payment = Payment::query()
                ->where('uuid', $session['client_reference_id'] ?? ($session['metadata']['payment_uuid'] ?? ''))
                ->orWhere('provider_reference', $session['id'] ?? '')
                ->first();
            if ($payment) {
                $webhook->update(['payment_id' => $payment->id]);
                $this->applyVerification($payment, [
                    'status' => ($session['payment_status'] ?? null) === 'paid' ? 'completed' : 'pending',
                    'amount_paisa' => isset($session['amount_total']) ? (int) $session['amount_total'] : null,
                    'reference' => $session['payment_intent'] ?? $session['id'] ?? null,
                    'signature_valid' => true,
                    'raw' => ['id' => $session['id'] ?? null, 'payment_intent' => $session['payment_intent'] ?? null, 'payment_status' => $session['payment_status'] ?? null],
                ]);
                $result = 'processed';
            }
        }
        $webhook->update(['processed_at' => now(), 'processing_result' => $result]);

        return ['duplicate' => false, 'webhook' => $webhook];
    }

    public function submitManualProof(Payment $payment, string $reference, ?string $proofPath): Payment
    {
        if ($payment->provider !== 'manual' || ! in_array($payment->status, ['pending', 'failed'], true)) {
            throw new InvalidArgumentException('Manual proof not accepted for this payment.');
        }
        $payment->update([
            'manual_reference' => $reference,
            'proof_path' => $proofPath,
            'status' => 'awaiting_verification',
            'expires_at' => now()->addDays(7),
        ]);

        return $payment;
    }

    /** Admin verifies a manual bank transfer against the statement. */
    public function verifyManual(Payment $payment, User $admin, bool $approve, ?string $reason = null): Payment
    {
        if ($payment->provider !== 'manual' || $payment->status !== 'awaiting_verification') {
            throw new InvalidArgumentException('Payment is not awaiting manual verification.');
        }
        $result = $approve
            ? $this->applyVerification($payment, ['status' => 'completed', 'amount_paisa' => $payment->amount_paisa, 'reference' => $payment->manual_reference, 'signature_valid' => true, 'raw' => ['verified_by' => $admin->id]])
            : $this->applyVerification($payment, ['status' => 'failed', 'amount_paisa' => null, 'reference' => $payment->manual_reference, 'signature_valid' => true, 'raw' => ['error' => $reason ?: 'Manual verification rejected']]);
        $this->audit->log($approve ? 'finance.payment.manual_verified' : 'finance.payment.manual_rejected', $payment, null, ['reason' => $reason], $admin);

        return $result;
    }

    /**
     * Admin refund (full/partial). Wallet reversal first (blocks if funds
     * already spent — policy: refund cannot overdraw; admin must resolve
     * via adjustment/payable outside this flow), then provider refund
     * where supported, otherwise a manual record with reference.
     */
    public function refund(Payment $payment, int $amountPaisa, string $reason, User $admin, ?string $manualReference = null, ?string $clientIdempotencyKey = null): PaymentRefund
    {
        if ($amountPaisa <= 0) {
            throw new InvalidArgumentException('Refund amount must be positive.');
        }

        return DB::transaction(function () use ($payment, $amountPaisa, $reason, $admin, $manualReference, $clientIdempotencyKey) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (! in_array($locked->status, ['completed', 'partially_refunded'], true)) {
                throw new InvalidArgumentException('Only completed payments can be refunded.');
            }
            $already = (int) PaymentRefund::query()->where('payment_id', $locked->id)
                ->whereIn('status', ['completed', 'manual_recorded'])->sum('amount_paisa');
            if ($already + $amountPaisa > $locked->amount_paisa) {
                throw new InvalidArgumentException('Refund exceeds refundable amount.');
            }

            // Final-audit fix: deterministic idempotency key (cumulative
            // refund target). A duplicate admin submit for the same
            // cumulative amount returns the original refund instead of
            // refunding twice; the same key dedupes at Stripe.
            $refundKey = $clientIdempotencyKey !== null && $clientIdempotencyKey !== ''
                ? 'refund:'.$locked->uuid.':client:'.$clientIdempotencyKey
                : 'refund:'.$locked->uuid.':'.($already + $amountPaisa);
            if ($existingRefund = PaymentRefund::query()->where('idempotency_key', $refundKey)->first()) {
                return $existingRefund;
            }
            $refund = PaymentRefund::create([
                'uuid' => (string) Str::uuid(),
                'payment_id' => $locked->id,
                'amount_paisa' => $amountPaisa,
                'currency' => $locked->currency,
                'status' => 'pending',
                'method' => 'manual',
                'reason' => $reason,
                'requested_by' => $admin->id,
                'idempotency_key' => $refundKey,
            ]);

            // Wallet reversal (throws InsufficientFunds if already spent).
            $entry = $this->wallets->debitForRefund($locked, $amountPaisa, 'refund-journal:'.$refund->uuid);

            $method = 'manual';
            $reference = $manualReference;
            $status = 'manual_recorded';
            if ($locked->provider === 'stripe') {
                $providerResult = $this->providers->provider('stripe')->refund($locked, $amountPaisa, $reason, $refundKey);
                $method = 'provider';
                $reference = $providerResult['reference'];
                $status = 'completed';
            }

            $refund->update([
                'status' => $status, 'method' => $method, 'provider_reference' => $reference,
                'journal_entry_id' => $entry->id, 'processed_by' => $admin->id, 'processed_at' => now(),
            ]);
            $locked->update([
                'status' => ($already + $amountPaisa >= $locked->amount_paisa) ? 'refunded' : 'partially_refunded',
            ]);
            Invoice::query()->where('payment_id', $locked->id)->update([
                'status' => $locked->status === 'refunded' ? 'refunded' : 'issued',
            ]);
            $this->audit->log('finance.payment.refunded', $locked, null, [
                'amount_paisa' => $amountPaisa, 'method' => $method, 'reference' => $reference, 'reason' => $reason,
            ], $admin);
            $locked->user->notify(new FinanceNotification('refund_issued', $amountPaisa, $locked->currency));

            return $refund->fresh();
        });
    }

    public function issueInvoice(Payment $payment): Invoice
    {
        if ($existing = Invoice::query()->where('payment_id', $payment->id)->first()) {
            return $existing;
        }
        $prefix = (string) $this->settings->get('finance.invoice_prefix', 'AA');
        $invoice = Invoice::create([
            'number' => $prefix.'-TMP-'.$payment->uuid,
            'user_id' => $payment->user_id,
            'payment_id' => $payment->id,
            'subtotal_paisa' => $payment->amount_paisa,
            'tax_paisa' => 0,
            'total_paisa' => $payment->amount_paisa,
            'currency' => $payment->currency,
            'status' => 'paid',
            'snapshot' => [
                'payment_uuid' => $payment->uuid,
                'provider' => $payment->provider,
                'purpose' => $payment->purpose,
                'amount_paisa' => $payment->amount_paisa,
                'currency' => $payment->currency,
                'customer_name' => $payment->user->name,
                'customer_email' => $payment->user->email,
                'issued_at' => now()->toIso8601String(),
            ],
            'issued_at' => now(),
        ]);
        $invoice->update(['number' => sprintf('%s-%s-%06d', $prefix, now()->format('Ymd'), $invoice->id)]);

        return $invoice;
    }

    /** Expire stale payments; re-verify processing ones first (reconciliation). */
    public function expireStalePayments(): array
    {
        $expired = 0;
        $recovered = 0;
        Payment::query()
            ->whereIn('status', ['pending', 'processing'])
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function ($payments) use (&$expired, &$recovered) {
                foreach ($payments as $payment) {
                    if ($payment->provider !== 'manual') {
                        try {
                            $verification = $this->providers->provider($payment->provider)->lookup($payment);
                            if ($verification['status'] === 'completed') {
                                $this->applyVerification($payment, $verification);
                                $recovered++;

                                continue;
                            }
                        } catch (\Throwable) {
                            // Provider unreachable: expire locally, reconciliation can revive via lookup later.
                        }
                    }
                    // Final-audit fix: conditional update — a payment that
                    // completed concurrently must not be overwritten to
                    // expired (it was credited; refund/duplicate handling
                    // keys off the completed status).
                    $updated = Payment::query()->whereKey($payment->id)
                        ->whereIn('status', ['pending', 'processing'])
                        ->update(['status' => 'expired']);
                    $expired += $updated;
                }
            });

        return ['expired' => $expired, 'recovered' => $recovered];
    }
}
