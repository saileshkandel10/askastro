<?php

namespace App\Modules\Finance\Events;

use App\Modules\Finance\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a payment is verified completed and the wallet credited
 * (exactly once — duplicate callbacks return before this). Listeners
 * (e.g. AstroShop gateway orders) settle their own domain state; the
 * money is already safely in the customer's wallet if they cannot.
 */
class PaymentCompleted
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment) {}
}
