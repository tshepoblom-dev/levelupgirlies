<?php

namespace Webkul\Stitch\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\Refund;
use Webkul\Stitch\Exceptions\StitchException;
use Webkul\Stitch\Helpers\Client;
use Webkul\Stitch\Helpers\StatusSync;
use Webkul\Stitch\Helpers\WebhookSignature;
use Webkul\Stitch\Payment\Stitch;

class StitchController extends Controller
{
    public const SESSION_KEY = 'stitch_order_id';

    public function __construct(
        protected RedirectCheckout $checkout,
        protected Stitch $stitch,
        protected Client $client,
        protected StatusSync $statusSync
    ) {}

    /**
     * Create the order, create a Stitch payment request and send the shopper to Stitch.
     */
    public function redirect()
    {
        $cart = Cart::getCart();

        if (! $cart || $cart->payment?->method !== 'stitch') {
            return redirect()->route('shop.checkout.cart.index');
        }

        try {
            $order = $this->checkout->pendingOrder($cart, self::SESSION_KEY);
        } catch (CouponUsageLimitExceededException) {
            return $this->checkout->couponFailure();
        }

        $payment = $order->payment;

        // Reloading the page reuses the payment request already created for this order.
        if (! empty($payment->additional['stitch_payment_url'])) {
            return redirect()->away($this->stitch->getHostedUrl($payment->additional['stitch_payment_url']));
        }

        try {
            $request = $this->client->createPaymentRequest($this->stitch->buildPaymentRequest($order));

            $url = $request['interaction']['url'] ?? null;

            if (empty($request['id']) || ! $url) {
                throw new StitchException('Missing id or interaction.url in create response.');
            }
        } catch (StitchException $e) {
            Log::warning('Stitch: could not create payment request', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return $this->checkout->abandon(self::SESSION_KEY, trans('stitch::app.shop.payment-error'));
        }

        $payment->additional = array_merge($payment->additional ?? [], [
            'stitch_payment_request_id' => $request['id'],
            'stitch_payment_url' => $url,
        ]);
        $payment->save();

        return redirect()->away($this->stitch->getHostedUrl($url));
    }

    /**
     * Shopper is back after paying. The query string "status" can be tampered with, so ask Stitch.
     */
    public function return()
    {
        if ($order = $this->checkout->sessionOrder(self::SESSION_KEY)) {
            try {
                $this->statusSync->syncOrder($order);
            } catch (StitchException $e) {
                Log::warning('Stitch: status check on return failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $this->checkout->finishReturn(self::SESSION_KEY);
    }

    /**
     * Shopper closed or failed the payment. Double-check with Stitch before cancelling.
     */
    public function cancel()
    {
        $order = $this->checkout->sessionOrder(self::SESSION_KEY);

        if ($order && ($id = $this->stitch->getPaymentRequestId($order))) {
            try {
                $status = $this->statusSync->syncOrder($order);

                if ($status === 'completed') {
                    return $this->checkout->finishReturn(self::SESSION_KEY);
                }

                if ($status === 'pending') {
                    $this->client->cancelPaymentRequest($id);
                }
            } catch (StitchException $e) {
                // e.g. a payment still in flight can't be cancelled; the scheduled sync will settle it.
                Log::info('Stitch: could not cancel payment request', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $this->checkout->abandon(self::SESSION_KEY, trans('stitch::app.shop.payment-cancelled'));
    }

    /**
     * Stitch webhook, delivered by Svix. Verify the signature, then act on fresh data.
     */
    public function webhook(Request $request)
    {
        $body = $request->getContent();

        $valid = WebhookSignature::verify(
            $body,
            $request->header('svix-id'),
            $request->header('svix-timestamp'),
            $request->header('svix-signature'),
            (string) $this->stitch->getConfigData('webhook_secret')
        );

        if (! $valid) {
            Log::warning('Stitch webhook: invalid signature');

            return response()->json(['received' => false], 401);
        }

        $client = json_decode($body, true)['data']['client'] ?? [];

        if ($node = $client['paymentInitiationRequests']['node'] ?? null) {
            return $this->handlePaymentEvent($node);
        }

        if ($node = $client['refunds']['node'] ?? null) {
            $this->handleRefundEvent($node);
        }

        return response()->json(['received' => true]);
    }

    protected function handlePaymentEvent(array $node)
    {
        $order = $this->orderFromReference($node['externalReference'] ?? null, 'order-');

        if (! $order || ! $this->stitch->getPaymentRequestId($order)) {
            Log::info('Stitch webhook: no matching order', ['reference' => $node['externalReference'] ?? null]);

            return response()->json(['received' => true]);
        }

        try {
            $this->statusSync->syncOrder($order);
        } catch (StitchException $e) {
            Log::warning('Stitch webhook: status check failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            // Non-200 makes Svix retry; the scheduled sync is the fallback.
            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }

    protected function handleRefundEvent(array $node): void
    {
        $refund = null;

        if (preg_match('/^refund-(\d+)$/', (string) ($node['externalReference'] ?? ''), $match)) {
            $refund = Refund::find($match[1]);
        }

        if (! $refund || $refund->order?->payment?->method !== 'stitch') {
            Log::info('Stitch webhook: refund not found', ['reference' => $node['externalReference'] ?? null]);

            return;
        }

        $status = $node['status']['__typename'] ?? $node['state']['__typename'] ?? null;
        $reason = $node['status']['reason'] ?? $node['state']['reason'] ?? null;

        $this->statusSync->noteRefund($refund->order, (string) ($node['id'] ?? $refund->id), (string) $status, $reason);
    }

    protected function orderFromReference(?string $reference, string $prefix): ?Order
    {
        if (! $reference || ! str_starts_with($reference, $prefix)) {
            return null;
        }

        $order = Order::find(substr($reference, strlen($prefix)));

        return $order?->payment?->method === 'stitch' ? $order : null;
    }
}
