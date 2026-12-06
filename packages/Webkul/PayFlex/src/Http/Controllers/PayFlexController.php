<?php

namespace Webkul\PayFlex\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\PayFlex\Exceptions\PayFlexException;
use Webkul\PayFlex\Helpers\Client;
use Webkul\PayFlex\Helpers\StatusSync;
use Webkul\PayFlex\Payment\PayFlex;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;

class PayFlexController extends Controller
{
    public const SESSION_KEY = 'payflex_order_id';

    public function __construct(
        protected RedirectCheckout $checkout,
        protected PayFlex $payFlex,
        protected Client $client,
        protected StatusSync $statusSync
    ) {}

    /**
     * Create the order, open a PayFlex checkout and send the shopper there.
     */
    public function redirect()
    {
        $cart = Cart::getCart();

        if (! $cart || $cart->payment?->method !== 'payflex') {
            return redirect()->route('shop.checkout.cart.index');
        }

        try {
            $order = $this->checkout->pendingOrder($cart, self::SESSION_KEY);
        } catch (CouponUsageLimitExceededException) {
            return $this->checkout->couponFailure();
        }

        try {
            $response = $this->client->createOrder($this->payFlex->buildOrderPayload($order));

            if (empty($response['orderId']) || empty($response['redirectUrl'])) {
                throw new PayFlexException('Missing orderId or redirectUrl in create order response.');
            }
        } catch (PayFlexException $e) {
            Log::warning('PayFlex: could not create order', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return $this->checkout->abandon(self::SESSION_KEY, trans('payflex::app.shop.payment-error'));
        }

        $payment = $order->payment;
        $payment->additional = array_merge($payment->additional ?? [], [
            'payflex_order_id' => (string) $response['orderId'],
            'payflex_token' => $response['token'] ?? null,
        ]);
        $payment->save();

        return redirect()->away($response['redirectUrl']);
    }

    /**
     * Shopper is back after paying. The query string is not trusted: check the status now so the
     * order is updated straight away.
     */
    public function return()
    {
        if ($order = $this->checkout->sessionOrder(self::SESSION_KEY)) {
            try {
                $this->statusSync->syncOrder($order);
            } catch (PayFlexException $e) {
                Log::warning('PayFlex: status check on return failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $this->checkout->finishReturn(self::SESSION_KEY);
    }

    /**
     * Shopper cancelled, or the payment failed or timed out: cancel here, keep the cart.
     */
    public function cancel()
    {
        $this->statusSync->cancelCheckout($this->checkout->sessionOrder(self::SESSION_KEY));

        return $this->checkout->abandon(self::SESSION_KEY, trans('payflex::app.shop.payment-cancelled'));
    }

    /**
     * Server-to-server status callback. PayFlex retries for about 30 minutes unless it gets a 2xx.
     */
    public function callback(Request $request, string $secret)
    {
        if (! hash_equals($this->payFlex->callbackSecret(), $secret)) {
            abort(404);
        }

        $payload = $request->json()->all();

        $order = Order::where('increment_id', $payload['merchantReference'] ?? null)->first();

        if (
            ! $order
            || empty($payload['orderId'])
            || $this->payFlex->getPayflexOrderId($order) !== (string) $payload['orderId']
        ) {
            Log::warning('PayFlex callback: unknown order', [
                'reference' => $payload['merchantReference'] ?? null,
                'payflex_order_id' => $payload['orderId'] ?? null,
            ]);

            return response()->json(['received' => true]);
        }

        try {
            $this->statusSync->syncOrder($order);
        } catch (PayFlexException $e) {
            Log::warning('PayFlex callback: status check failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            // Non-2xx makes PayFlex retry; the scheduled sync is the fallback after that.
            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }
}
