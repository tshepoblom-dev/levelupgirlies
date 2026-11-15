<?php

namespace Webkul\PayJustNow\Listeners;

use Illuminate\Validation\ValidationException;
use Webkul\PayJustNow\Exceptions\PayJustNowException;
use Webkul\PayJustNow\Helpers\Client;
use Webkul\PayJustNow\Payment\PayJustNow;
use Webkul\Payment\Helpers\RedirectCheckout;

/**
 * Sends admin refunds for PayJustNow orders to PayJustNow.
 *
 * Runs inside the refund's DB transaction, so throwing here rolls the Bagisto refund back.
 */
class Refund
{
    public function __construct(
        protected Client $client,
        protected PayJustNow $payJustNow
    ) {}

    public function handle($refund): void
    {
        $order = $refund->order;

        if ($order->payment?->method !== 'payjustnow') {
            return;
        }

        $token = $this->payJustNow->getCheckoutToken($order);

        try {
            if (! $token) {
                throw new PayJustNowException('no PayJustNow checkout token on this order');
            }

            $response = $this->client->refund([
                'requestId' => 'refund-'.$refund->id,
                'checkoutToken' => $token,
                'merchantRefundReference' => (string) $refund->id,
                'refundAmountCents' => RedirectCheckout::toCents($refund->grand_total),
                'refundDescription' => 'Refund for order #'.$order->increment_id,
            ]);

            if (($response['refundStatus'] ?? null) !== 'SUCCESS') {
                throw new PayJustNowException($response['refundStatusDescription'] ?? ($response['refundStatus'] ?? 'unknown response'));
            }
        } catch (PayJustNowException $e) {
            $message = trans('payjustnow::app.refund.failed', ['reason' => $e->getMessage()]);

            session()->flash('error', $message);

            throw ValidationException::withMessages(['refund' => $message]);
        }
    }
}
