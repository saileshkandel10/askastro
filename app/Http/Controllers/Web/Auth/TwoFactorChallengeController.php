<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phase 11 MFA login challenge. Reached only with a pending user id in
 * the session (set after a correct password); accepts a TOTP code or a
 * single-use recovery code. Rate-limited via throttle:two-factor.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuthService $auth,
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('mfa_pending_user_id')) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $userId = $request->session()->get('mfa_pending_user_id');
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user) {
            return redirect()->route('login');
        }

        if (! $this->twoFactor->verifyChallenge($user, $data['code'])) {
            throw ValidationException::withMessages([
                'code' => [__('app.phase11.mfa.invalid_code')],
            ]);
        }

        $remember = (bool) $request->session()->pull('mfa_remember', false);
        $request->session()->forget('mfa_pending_user_id');
        Auth::guard('web')->login($user, $remember);
        $this->auth->assertActive($user);

        return redirect()->intended(route($this->auth->completeWebLogin($request, $user)));
    }
}
