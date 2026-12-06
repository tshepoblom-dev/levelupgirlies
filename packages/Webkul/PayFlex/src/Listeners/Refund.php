<?php

namespace Webkul\PayFlex\Listeners;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\PayFlex\Exceptions\PayFlexException;
use Webkul\PayFlex\Helpers\Client;
use Webkul\PayFlex\Payment\PayFlex;

/**
 * Sends admin refunds for PayFlex orders to PayFlex.
 *
 * Runs inside the refund's DB transaction, so throwing here rolls the Bagisto refund back.
 */
class Refund
{
    public function __construct(
        protected Client $client,
        protected PayFlex $payFlex
    ) {}

    public function handle($refund): void
    {
        $order = $refund->order;

        if ($order->payment?->method !== 'payflex') {
            return;
        }

        $orderId = $this->payFlex->getPayflexOrderId($order);

        try {
            if (! $orderId) {
                throw new PayFlexException('no PayFlex order id on this order');
            }

            $this->client->refund($orderId, [
                'requestId' => (string) Str::uuid(),
                'amount' => PayFlex::money($refund->grand_total),
                'merchantRefundReference' => 'refund-'.$refund->id,
            ]);
        } catch (PayFlexException $e) {
            $message = trans('payflex::app.refund.failed', ['reason' => $e->getMessage()]);

            session()->flash('error', $message);

            throw ValidationException::withMessages(['refund' => $message]);
        }
    }
}
