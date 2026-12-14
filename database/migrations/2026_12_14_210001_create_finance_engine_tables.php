<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 financial engine. Money is ALWAYS integer paisa (BIGINT) + currency.
 * journal_entries/journal_lines/wallet_transactions are append-only; the
 * application layer refuses updates/deletes (corrections are reversals).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 32)->unique();
            $t->string('name');
            $t->string('type', 24); // asset|liability|revenue|expense|equity
            $t->char('currency', 3)->default('NPR');
            $t->string('normal_balance', 8); // debit|credit
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('is_system')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['type', 'currency']);
        });

        Schema::create('wallets', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('type', 32); // customer|astrologer_earnings
            $t->char('currency', 3)->default('NPR');
            $t->bigInteger('available_paisa')->default(0);
            $t->bigInteger('pending_paisa')->default(0);
            $t->bigInteger('reserved_paisa')->default(0);
            $t->bigInteger('promo_paisa')->default(0);
            $t->bigInteger('coin_balance')->default(0);
            $t->string('status', 24)->default('active'); // active|frozen|closed
            $t->unsignedBigInteger('version')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'type', 'currency']);
            $t->index(['type', 'status']);
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('description');
            $t->char('currency', 3)->default('NPR');
            $t->string('idempotency_key')->unique();
            $t->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->timestamp('posted_at');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->json('metadata')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['reference_type', 'reference_id']);
            $t->index('posted_at');
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $t->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('wallet_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('bucket', 24)->nullable(); // available|pending|reserved|promo
            $t->bigInteger('debit_paisa')->default(0);
            $t->bigInteger('credit_paisa')->default(0);
            $t->string('memo')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['ledger_account_id', 'created_at']);
            $t->index(['wallet_id', 'bucket']);
        });

        Schema::create('wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('type', 48);
            $t->string('bucket', 24);
            $t->string('direction', 8); // credit|debit
            $t->bigInteger('amount_paisa'); // signed delta applied to bucket
            $t->bigInteger('balance_after_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('idempotency_key')->nullable();
            $t->string('description')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['wallet_id', 'created_at']);
            $t->index(['reference_type', 'reference_id']);
        });

        Schema::create('wallet_holds', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('service', 32)->nullable();
            $t->bigInteger('available_paisa')->default(0);
            $t->bigInteger('promo_paisa')->default(0);
            $t->bigInteger('total_paisa');
            $t->string('status', 24)->default('held'); // held|captured|released|expired
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('captured_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->string('idempotency_key')->unique();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['wallet_id', 'status']);
        });

        Schema::create('coin_packages', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name_en');
            $t->string('name_ne')->nullable();
            $t->string('name_hi')->nullable();
            $t->bigInteger('price_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->unsignedBigInteger('coins');
            $t->unsignedBigInteger('bonus_coins')->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('wallet_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('provider', 32);
            $t->string('purpose', 32); // wallet_recharge|coin_package
            $t->foreignId('coin_package_id')->nullable()->constrained()->nullOnDelete();
            $t->bigInteger('amount_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('status', 32)->default('pending'); // pending|processing|awaiting_verification|completed|failed|expired|refunded|partially_refunded|cancelled
            $t->string('provider_reference')->nullable()->index();
            $t->string('transaction_uuid')->nullable()->index();
            $t->string('idempotency_key')->unique();
            $t->string('manual_reference')->nullable();
            $t->string('proof_path')->nullable();
            $t->text('failure_reason')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->json('request_payload')->nullable();
            $t->json('response_payload')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['provider', 'status']);
            $t->index(['user_id', 'created_at']);
            $t->index(['status', 'expires_at']);
        });

        Schema::create('coin_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $t->foreignId('coin_package_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('type', 32); // purchase|bonus|redeem|refund|adjustment
            $t->bigInteger('coins'); // signed
            $t->bigInteger('balance_after');
            $t->bigInteger('value_paisa')->default(0);
            $t->string('idempotency_key')->unique();
            $t->json('metadata')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['wallet_id', 'created_at']);
        });

        Schema::create('payment_webhooks', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 32);
            $t->string('event_id');
            $t->string('event_type')->nullable();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('signature_valid')->default(false);
            $t->json('payload')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->string('processing_result')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
        });

        Schema::create('payment_refunds', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->bigInteger('amount_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('status', 32)->default('pending'); // pending|completed|failed|manual_recorded
            $t->string('method', 32); // provider|manual|wallet_reversal
            $t->string('provider_reference')->nullable();
            $t->text('reason');
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('processed_at')->nullable();
            $t->string('idempotency_key')->unique();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['payment_id', 'status']);
        });

        Schema::create('commission_rules', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('scope', 32); // global|astrologer|service|promotional
            $t->foreignId('astrologer_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('service', 32)->nullable();
            $t->unsignedInteger('percent_bps')->nullable();
            $t->bigInteger('fixed_paisa')->nullable();
            $t->bigInteger('min_paisa')->nullable();
            $t->bigInteger('max_paisa')->nullable();
            $t->integer('priority')->default(0);
            $t->timestamp('effective_from')->nullable();
            $t->timestamp('effective_until')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['scope', 'is_active', 'priority']);
        });

        Schema::create('astrologer_earnings', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('astrologer_profile_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('service', 32)->nullable();
            $t->bigInteger('gross_paisa');
            $t->bigInteger('commission_paisa');
            $t->bigInteger('net_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('status', 24)->default('pending'); // pending|available|paid|reversed
            $t->timestamp('available_at')->nullable();
            $t->timestamp('settled_at')->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('idempotency_key')->unique();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['wallet_id', 'status']);
            $t->index(['status', 'available_at']);
        });

        Schema::create('commission_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('commission_rule_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('astrologer_earning_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('astrologer_profile_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('service', 32)->nullable();
            $t->bigInteger('gross_paisa');
            $t->unsignedInteger('percent_bps')->nullable();
            $t->bigInteger('commission_paisa');
            $t->bigInteger('net_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('scope_applied', 32);
            $t->json('snapshot');
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['astrologer_profile_id', 'created_at']);
        });

        Schema::create('astrologer_payout_methods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('type', 24); // bank|esewa|khalti|fonepay
            $t->string('account_name');
            $t->text('account_number'); // encrypted cast
            $t->string('bank_name')->nullable();
            $t->string('branch')->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['user_id', 'is_active']);
        });

        Schema::create('withdrawal_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $t->foreignId('payout_method_id')->nullable()->constrained('astrologer_payout_methods')->restrictOnDelete();
            $t->bigInteger('amount_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('status', 24)->default('pending'); // pending|approved|rejected|paid|cancelled
            $t->text('reason')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('idempotency_key')->unique();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['user_id', 'status']);
        });

        Schema::create('payout_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('withdrawal_request_id')->constrained()->restrictOnDelete();
            $t->bigInteger('amount_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('method', 24);
            $t->string('reference');
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('paid_at');
            $t->json('metadata')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $t->bigInteger('subtotal_paisa');
            $t->bigInteger('tax_paisa')->default(0);
            $t->bigInteger('total_paisa');
            $t->char('currency', 3)->default('NPR');
            $t->string('status', 24)->default('issued'); // issued|paid|refunded|void
            $t->json('snapshot');
            $t->timestamp('issued_at');
            $t->timestamps();
            $t->index(['user_id', 'issued_at']);
        });

        Schema::create('currency_exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->char('base_currency', 3);
            $t->char('quote_currency', 3);
            $t->string('rate', 32); // decimal string, never float
            $t->timestamp('effective_at');
            $t->string('source')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['base_currency', 'quote_currency', 'effective_at'], 'fx_pair_effective_unique');
        });
    }

    public function down(): void
    {
        foreach ([
            'currency_exchange_rates', 'invoices', 'payout_transactions', 'withdrawal_requests',
            'astrologer_payout_methods', 'commission_records', 'astrologer_earnings', 'commission_rules',
            'payment_refunds', 'payment_webhooks', 'coin_transactions', 'payments', 'coin_packages',
            'wallet_holds', 'wallet_transactions', 'journal_lines', 'journal_entries', 'wallets',
            'ledger_accounts',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
