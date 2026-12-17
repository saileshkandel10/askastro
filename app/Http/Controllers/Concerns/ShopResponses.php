<?php

namespace App\Http\Controllers\Concerns;

use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopCart;
use App\Modules\Shop\Services\ShopCartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** Web AstroShop actions: JSON envelope for XHR, redirect+flash for Inertia. */
trait ShopResponses
{
    protected function shopOk(Request $request, mixed $data, ?string $redirectTo = null, ?string $message = null, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
        }

        return redirect()->to($redirectTo ?: url()->previous())->with('success', $message);
    }

    protected function shopFail(Request $request, \Throwable $e): JsonResponse|RedirectResponse
    {
        [$code, $message, $status] = match (true) {
            $e instanceof ShopException => [$e->errorCode, $e->getMessage(), $e->status],
            $e instanceof InsufficientFundsException => ['insufficient_funds', __('app.shop.errors.insufficient_funds'), 422],
            $e instanceof ProviderNotConfiguredException => ['provider_not_configured', __('app.shop.errors.provider_not_configured'), 503],
            default => throw $e,
        };
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
        }

        return back()->withInput()->withErrors(['shop' => $message]);
    }

    /**
     * Resolve the cart for web (cookie guest token) or API (header).
     * A freshly minted guest token is queued as a cookie on web.
     */
    protected function shopCart(Request $request, ShopCartService $carts): ShopCart
    {
        $token = $request->header('X-Cart-Token') ?: $request->cookie('shop_cart_token');
        $result = $carts->forActor($request->user(), $token);
        if ($result['guest_token'] && ! $request->is('api/*')) {
            Cookie::queue('shop_cart_token', $result['guest_token'], 60 * 24 * 30);
        }
        $request->attributes->set('shop_guest_token', $result['guest_token']);

        return $result['cart'];
    }
}
