<?php

namespace Webkul\PayJustNow\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\PayJustNow\Exceptions\PayJustNowException;
use Webkul\PayJustNow\Helpers\Client;
use Webkul\PayJustNow\Helpers\StatusSync;
use Webkul\PayJustNow\Payment\PayJustNow;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;

class PayJustNowController extends Controller
{
    public const SESSION_KEY = 'payjustnow_order_id';

    public function __construct(
        protected RedirectCheckout $checkout,
        protected PayJustNow $payJustNow,
        protected Client $client,
        protected StatusSync $statusSync
    ) {}

    /**
     * Create the order, open a PayJustNow checkout and send the shopper there.
     */
    public function redirect()
    {
        $cart = Cart::getCart();

        if (! $cart || $cart->payment?->method !== 'payjustnow') {
            return redirect()->route('shop.checkout.cart.index');
        }

        try {
            $order = $this->checkout->pendingOrder($cart, self::SESSION_KEY);
        } catch (CouponUsageLimitExceededException) {
            return $this->checkout->couponFailure();
        }

        try {
            $response = $this->client->create($this->payJustNow->buildCheckoutPayload($order));

            if (empty($response['checkoutToken']) || empty($response['paymentUrl'])) {
                throw new PayJustNowException('Missing checkoutToken or paymentUrl in create response.');
            }
        } catch (PayJustNowException $e) {
            Log::warning('PayJustNow: could not create checkout', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return $this->checkout->abandon(self::SESSION_KEY, trans('payjustnow::app.shop.payment-error'));
        }

        $payment = $order->payment;
        $payment->additional = array_merge($payment->additional ?? [], [
            'checkout_token' => $response['checkoutToken'],
        ]);
        $payment->save();

        // PayJustNow does not allow iframes: full-page redirect.
        return redirect()->away($response['paymentUrl']);
    }

    /**
     * Shopper is back after paying. Check the status now so the order is updated straight away.
     */
    public function return()
    {
        if ($order = $this->checkout->sessionOrder(self::SESSION_KEY)) {
            try {
                $this->statusSync->syncOrder($order);
            } catch (PayJustNowException $e) {
                Log::warning('PayJustNow: status check on return failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $this->checkout->finishReturn(self::SESSION_KEY);
    }

    /**
     * Shopper cancelled on PayJustNow: cancel there and here, keep the cart.
     */
    public function cancel()
    {
        $this->statusSync->cancelCheckout($this->checkout->sessionOrder(self::SESSION_KEY));

        return $this->checkout->abandon(self::SESSION_KEY, trans('payjustnow::app.shop.payment-cancelled'));
    }

    /**
     * Server-to-server status callback. PayJustNow retries 3 times unless it gets HTTP 200.
     */
    public function callback(Request $request)
    {
        $payload = $request->json()->all();

        // The callback signature header isn't documented. Log a mismatch, but stay safe either way:
        // the status we act on always comes from our own signed getstatus call.
        $signature = $request->header('X-Signature');

        if ($signature !== null && ! $this->client->verify($request->getContent(), $signature)) {
            Log::warning('PayJustNow callback: signature mismatch', ['token' => $payload['checkoutToken'] ?? null]);
        }

        $order = Order::where('increment_id', $payload['merchantOrderReference'] ?? null)->first();

        if (! $order || $this->payJustNow->getCheckoutToken($order) !== ($payload['checkoutToken'] ?? null)) {
            Log::warning('PayJustNow callback: unknown order', ['reference' => $payload['merchantOrderReference'] ?? null]);

            return response()->json(['received' => true]);
        }

        try {
            $this->statusSync->syncOrder($order);
        } catch (PayJustNowException $e) {
            Log::warning('PayJustNow callback: status check failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            // Non-200 makes PayJustNow retry; the scheduled sync is the fallback after that.
            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }
}
