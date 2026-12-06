<?php

namespace Webkul\PayFlex\Helpers;

use Illuminate\Support\Facades\Log;
use Webkul\PayFlex\Exceptions\PayFlexException;
use Webkul\PayFlex\Payment\PayFlex;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;

/**
 * Brings a store order in line with its PayFlex order status.
 *
 * PayFlex callbacks and return redirects are unsigned, so the status we act on
 * always comes from our own authenticated GET /order/{orderId} call.
 */
class StatusSync
{
    public function __construct(
        protected Client $client,
        protected PayFlex $payFlex,
        protected RedirectCheckout $checkout
    ) {}

    /**
     * Fetch the live status for the order and apply it. Returns the PayFlex orderStatus.
     */
    public function syncOrder(Order $order): ?string
    {
        $orderId = $this->payFlex->getPayflexOrderId($order);

        if (! $orderId || $order->payment?->method !== 'payflex') {
            return null;
        }

        $status = $this->client->getOrder($orderId);

        $this->apply($order, $status);

        return $status['orderStatus'] ?? null;
    }

    /**
     * Apply a GET /order response to the order.
     */
    public function apply(Order $order, array $status): void
    {
        if (! $this->belongsTo($order, $status)) {
            Log::warning('PayFlex: order id mismatch', ['order_id' => $order->id, 'payflex_order_id' => $status['orderId'] ?? null]);

            return;
        }

        $state = $status['orderStatus'] ?? null;

        if (in_array($state, PayFlex::PAID_STATUSES, true)) {
            if (RedirectCheckout::toCents($status['amount'] ?? -1) !== RedirectCheckout::toCents($order->grand_total)) {
                Log::warning('PayFlex: paid amount does not match order total', [
                    'order_id' => $order->id,
                    'paid_amount' => $status['amount'] ?? null,
                ]);

                return;
            }

            $this->checkout->markPaid($order, 'payflex', [
                'transaction_id' => $this->payFlex->getPayflexOrderId($order),
                'status' => $state,
                'amount' => PayFlex::money($status['amount']),
                'data' => $status,
            ]);

            return;
        }

        if (in_array($state, PayFlex::CANCELLED_STATUSES, true)) {
            $this->checkout->cancelPending($order);
        }
    }

    /**
     * Shopper came back through the cancel URL. PayFlex has no cancel API, so check the order
     * hasn't been paid after all, then cancel it locally.
     */
    public function cancelCheckout(?Order $order): void
    {
        if (! $order || $order->status !== Order::STATUS_PENDING_PAYMENT) {
            return;
        }

        try {
            $status = $this->syncOrder($order);

            if (in_array($status, PayFlex::PAID_STATUSES, true)) {
                return;
            }
        } catch (PayFlexException $e) {
            Log::warning('PayFlex: could not check order before cancelling', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        $this->checkout->cancelPending($order->refresh());
    }

    /**
     * The response must be for the PayFlex order we stored (or, if it has no orderId, our reference).
     */
    protected function belongsTo(Order $order, array $status): bool
    {
        if (isset($status['orderId'])) {
            return (string) $status['orderId'] === (string) $this->payFlex->getPayflexOrderId($order);
        }

        return ($status['merchantReference'] ?? null) === (string) $order->increment_id;
    }
}
