<?php

namespace App\Http\Controllers\Concerns;

use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Puja\Exceptions\PujaException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Web e-Puja actions: JSON envelope for XHR, redirect+flash for Inertia forms. */
trait PujaResponses
{
    protected function pujaOk(Request $request, mixed $data, ?string $redirectTo = null, ?string $message = null, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
        }

        return redirect()->to($redirectTo ?: url()->previous())->with('success', $message);
    }

    protected function pujaFail(Request $request, \Throwable $e): JsonResponse|RedirectResponse
    {
        [$code, $message, $status] = match (true) {
            $e instanceof PujaException => [$e->errorCode, $e->getMessage(), $e->status],
            $e instanceof InsufficientFundsException => ['insufficient_funds', __('app.puja.errors.insufficient_funds'), 422],
            default => throw $e,
        };
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
        }

        return back()->withInput()->withErrors(['puja' => $message]);
    }
}
