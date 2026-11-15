<?php

namespace Webkul\PayJustNow\Helpers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Webkul\PayJustNow\Exceptions\PayJustNowException;
use Webkul\PayJustNow\Payment\PayJustNow;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;

/**
 * Brings a store order in line with its PayJustNow checkout status.
 *
 * Status always comes from a signed getstatus call, never from an unverified payload.
 */
class StatusSync
{
    public function __construct(
        protected Client $client,
        protected PayJustNow $payJustNow,
        protected RedirectCheckout $checkout
    ) {}

    /**
     * Fetch the live status for the order and apply it. Returns the PayJustNow status.
     */
    public function syncOrder(Order $order, bool $cancelExpired = false): ?string
    {
        $token = $this->payJustNow->getCheckoutToken($order);

        if (! $token || $order->payment?->method !== 'payjustnow') {
            return null;
        }

        $status = $this->client->getStatus($token);

        $this->apply($order, $status);

        if (
            $cancelExpired
            && ($status['checkoutPaymentStatus'] ?? null) === 'PENDING_ORDER'
            && ! empty($status['expiresAt'])
            && Carbon::parse($status['expiresAt'])->isPast()
        ) {
            $this->cancelCheckout($order);
        }

        return $status['checkoutPaymentStatus'] ?? null;
    }

    /**
     * Apply a getstatus response to the order.
     */
    public function apply(Order $order, array $status): void
    {
        if (($status['checkoutToken'] ?? null) !== $this->payJustNow->getCheckoutToken($order)) {
            Log::warning('PayJustNow: checkout token mismatch', ['order_id' => $order->id]);

            return;
        }

        $state = $status['checkoutPaymentStatus'] ?? null;

        if (in_array($state, PayJustNow::PAID_STATUSES, true)) {
            if ((int) ($status['checkoutTotalCents'] ?? -1) !== RedirectCheckout::toCents($order->grand_total)) {
                Log::warning('PayJustNow: paid amount does not match order total', [
                    'order_id' => $order->id,
                    'paid_cents' => $status['checkoutTotalCents'] ?? null,
                ]);

                return;
            }

            $this->checkout->markPaid($order, 'payjustnow', [
                'transaction_id' => $status['checkoutToken'],
                'status' => $state,
                'amount' => ((int) $status['checkoutTotalCents']) / 100,
                'data' => $status,
            ]);

            return;
        }

        if (in_array($state, PayJustNow::CANCELLED_STATUSES, true)) {
            $this->checkout->cancelPending($order);
        }
    }

    /**
     * Cancel the checkout at PayJustNow (if still possible) and the order locally.
     */
    public function cancelCheckout(?Order $order): void
    {
        if (! $order || $order->status !== Order::STATUS_PENDING_PAYMENT) {
            return;
        }

        if ($token = $this->payJustNow->getCheckoutToken($order)) {
            try {
                $this->client->cancel($token);
            } catch (PayJustNowException $e) {
                // Already paid? Then don't cancel locally; the status sync will mark it paid.
                try {
                    $status = $this->client->getStatus($token);

                    if (in_array($status['checkoutPaymentStatus'] ?? null, PayJustNow::PAID_STATUSES, true)) {
                        $this->apply($order, $status);

                        return;
                    }
                } catch (PayJustNowException) {
                    Log::warning('PayJustNow: could not cancel or check checkout', ['order_id' => $order->id]);
                }
            }
        }

        $this->checkout->cancelPending($order);
    }
}
