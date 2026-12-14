<?php

namespace App\Modules\Finance\Notifications;

use App\Models\User;
use App\Modules\Finance\Support\Money;
use App\Modules\Notifications\Notifications\TemplatedNotification;

class FinanceNotification extends TemplatedNotification
{
    public function __construct(
        private readonly string $key,
        private readonly int $amountPaisa,
        private readonly string $currency = 'NPR',
    ) {}

    protected function templateKey(): string
    {
        return $this->key;
    }

    protected function channels(): array
    {
        return ['database', 'mail'];
    }

    protected function placeholders(User $user): array
    {
        return [
            'name' => $user->name,
            'app_name' => $this->appName(),
            'amount' => Money::toDecimalString($this->amountPaisa, false),
            'currency' => $this->currency,
        ];
    }

    protected function fallback(User $user): array
    {
        return [
            'subject' => __('app.finance.notifications.'.$this->key),
            'body' => __('app.finance.notifications.'.$this->key),
        ];
    }
}
