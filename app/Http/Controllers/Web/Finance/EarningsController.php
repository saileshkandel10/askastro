<?php

namespace App\Http\Controllers\Web\Finance;

use App\Http\Controllers\Controller;
use App\Modules\Astrologers\Services\AstrologerProfileService;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Services\WithdrawalService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EarningsController extends Controller
{
    public function __construct(
        private readonly AstrologerProfileService $profiles,
        private readonly WalletService $wallets,
        private readonly WithdrawalService $withdrawals,
        private readonly SettingsService $settings,
    ) {}

    private function assertApproved(Request $request): void
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($request->user()->hasRole('astrologer') && $profile->status === 'approved', 403);
    }

    public function index(Request $request): Response
    {
        $this->assertApproved($request);
        $user = $request->user();
        $wallet = $this->wallets->earningsWallet($user);

        return Inertia::render('Astrologer/Earnings', [
            'wallet' => $wallet->only(['available_paisa', 'pending_paisa', 'reserved_paisa', 'promo_paisa', 'currency', 'status']),
            'earnings' => AstrologerEarning::query()->where('wallet_id', $wallet->id)->latest()->paginate(15)->withQueryString(),
            'withdrawals' => WithdrawalRequest::query()->where('user_id', $user->id)->with('payout')->latest()->limit(30)->get()
                ->map(fn (WithdrawalRequest $w) => [
                    'uuid' => $w->uuid, 'amount_paisa' => $w->amount_paisa, 'currency' => $w->currency,
                    'status' => $w->status, 'reason' => $w->reason, 'created_at' => $w->created_at,
                    'payout_reference' => $w->payout?->reference,
                ]),
            'payoutMethods' => AstrologerPayoutMethod::query()->where('user_id', $user->id)->where('is_active', true)->get()
                ->map(fn (AstrologerPayoutMethod $m) => [
                    'id' => $m->id, 'type' => $m->type, 'account_name' => $m->account_name,
                    'masked_account' => $m->maskedAccount(), 'bank_name' => $m->bank_name,
                    'branch' => $m->branch, 'is_default' => $m->is_default,
                ]),
            'limits' => ['min_withdrawal_paisa' => (int) $this->settings->get('finance.min_withdrawal_paisa', 50000)],
        ]);
    }

    public function storePayoutMethod(Request $request)
    {
        $this->assertApproved($request);
        $data = $request->validate([
            'type' => ['required', 'in:bank,esewa,khalti,fonepay'],
            'account_name' => ['required', 'string', 'max:128'],
            'account_number' => ['required', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'branch' => ['nullable', 'string', 'max:128'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['is_default'])) {
            AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
        }
        AstrologerPayoutMethod::create(array_merge($data, ['user_id' => $request->user()->id, 'is_active' => true]));

        return back()->with('success', __('app.finance.payout_method_saved'));
    }

    public function withdraw(Request $request)
    {
        $this->assertApproved($request);
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'payout_method_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            $this->withdrawals->request($request->user(), $data['amount_paisa'], $data['payout_method_id'] ?? null, $data['idempotency_key']);
        } catch (\Throwable $e) {
            return back()->withErrors(['amount_paisa' => $e->getMessage()]);
        }

        return back()->with('success', __('app.finance.withdrawal_requested'));
    }
}
