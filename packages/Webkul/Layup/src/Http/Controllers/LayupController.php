<?php

namespace Webkul\Layup\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Layup\Exceptions\LayupException;
use Webkul\Layup\Helpers\Client;
use Webkul\Layup\Helpers\StateSync;
use Webkul\Layup\Payment\Layup;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;

class LayupController extends Controller
{
    public const SESSION_KEY = 'layup_order_id';

    public function __construct(
        protected RedirectCheckout $checkout,
        protected Layup $layup,
        protected Client $client,
        protected StateSync $stateSync
    ) {}

    /**
     * Create the order, open a Layup lay-by and send the shopper to Layup to pay the deposit.
     */
    public function redirect()
    {
        $cart = Cart::getCart();

        if (! $cart || $cart->payment?->method !== 'layup') {
            return redirect()->route('shop.checkout.cart.index');
        }

        try {
            $order = $this->checkout->pendingOrder($cart, self::SESSION_KEY);
        } catch (CouponUsageLimitExceededException) {
            return $this->checkout->couponFailure();
        }

        // Reloading the page reuses the Layup order already created for this store order.
        if ($layupOrderId = $this->layup->getLayupOrderId($order)) {
            return redirect()->away($this->layup->getWidgetUrl($layupOrderId));
        }

        try {
            $layupOrder = $this->client->createOrder($this->layup->buildOrderPayload($order));

            if (empty($layupOrder['_id'])) {
                throw new LayupException('Missing _id in create order response.');
            }
        } catch (LayupException $e) {
            Log::warning('Layup: could not create order', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return $this->checkout->abandon(self::SESSION_KEY, trans('layup::app.shop.payment-error'));
        }

        $payment = $order->payment;
        $payment->additional = array_merge($payment->additional ?? [], [
            'layup_order_id' => $layupOrder['_id'],
        ]);
        $payment->save();

        return redirect()->away($this->layup->getWidgetUrl($layupOrder['_id']));
    }

    /**
     * Shopper is back from Layup. Check the state now, then show the order.
     */
    public function return()
    {
        if ($order = $this->checkout->sessionOrder(self::SESSION_KEY)) {
            try {
                $this->stateSync->syncOrder($order);
            } catch (LayupException $e) {
                Log::warning('Layup: state check on return failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $this->checkout->finishReturn(self::SESSION_KEY);
    }

    /**
     * Layup webhook: {"type": "ORDERPLACED", "body": {"orderId": "...", "orderRef": "..."}}.
     *
     * Webhooks are unsigned, so the URL carries a secret and the payload is only a trigger.
     */
    public function webhook(Request $request, string $secret)
    {
        $expected = (string) $this->layup->getConfigData('webhook_secret');

        if ($expected === '' || ! hash_equals($expected, $secret)) {
            Log::warning('Layup webhook: bad secret');

            return response()->json(['received' => false], 404);
        }

        $layupOrderId = $request->input('body.orderId');

        $order = Order::where('increment_id', $request->input('body.orderRef'))->first();

        if (! $order || ! $layupOrderId || $this->layup->getLayupOrderId($order) !== $layupOrderId) {
            Log::info('Layup webhook: no matching order', $request->only('type', 'body'));

            return response()->json(['received' => true]);
        }

        try {
            $this->stateSync->syncOrder($order);
        } catch (LayupException $e) {
            Log::warning('Layup webhook: state check failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            // Non-200 makes Layup retry (up to 5 times); the hourly sync is the fallback.
            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }
}
