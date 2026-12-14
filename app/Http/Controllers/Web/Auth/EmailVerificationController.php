<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\AuthService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route(app(AuthService::class)->homeRouteFor($request->user()));
        }

        return Inertia::render('Auth/VerifyEmail', [
            'email' => $request->user()->email,
        ]);
    }

    /** Signed link target (route name verification.verify). */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, __('auth.unauthorized'));
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('login')->with('success', __('auth.verify.already_verified'));
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        $target = $request->user() !== null && $request->user()->id === $user->id
            ? route(app(AuthService::class)->homeRouteFor($user))
            : route('login');

        return redirect($target)->with('success', __('auth.verify.verified'));
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return back()->with('success', __('auth.verify.already_verified'));
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', __('auth.verify.sent'));
    }
}
