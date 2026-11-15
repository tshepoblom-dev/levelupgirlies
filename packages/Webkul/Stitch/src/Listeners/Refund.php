<?php

namespace Webkul\Stitch\Listeners;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Stitch\Exceptions\StitchException;
use Webkul\Stitch\Helpers\Client;
use Webkul\Stitch\Payment\Stitch;

/**
 * Sends admin refunds for Stitch orders to Stitch.
 *
 * Runs inside the refund's DB transaction, so throwing here rolls the Bagisto refund back.
 * Stitch processes refunds asynchronously; the outcome arrives by webhook as an order comment.
 */
class Refund
{
    public function __construct(
        protected Client $client,
        protected Stitch $stitch
    ) {}

    public function handle($refund): void
    {
        $order = $refund->order;

        if ($order->payment?->method !== 'stitch') {
            return;
        }

        try {
            $paymentRequestId = $this->stitch->getPaymentRequestId($order)
                ?? throw new StitchException('no Stitch payment request on this order');

            $this->client->refund([
                'amount' => Stitch::money($refund->grand_total),
                'reason' => 'requested_by_user',
                'nonce' => 'refund-'.$refund->id,
                'clearingType' => 'DEFAULT',
                'beneficiaryReference' => Str::limit('Refund '.$order->increment_id, 30, ''),
                'paymentRequestId' => $paymentRequestId,
                'externalReference' => 'refund-'.$refund->id,
            ]);
        } catch (StitchException $e) {
            $message = trans('stitch::app.refund.failed', ['reason' => $e->getMessage()]);

            session()->flash('error', $message);

            throw ValidationException::withMessages(['refund' => $message]);
        }
    }
}
