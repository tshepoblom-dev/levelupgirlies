<?php

namespace Webkul\Stitch\Helpers;

use Illuminate\Support\Facades\Log;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Stitch\Payment\Stitch;

/**
 * Brings a store order in line with its Stitch payment request.
 *
 * Status always comes from our own authenticated API call, never from the redirect query string.
 */
class StatusSync
{
    public function __construct(
        protected Client $client,
        protected Stitch $stitch,
        protected RedirectCheckout $checkout,
        protected OrderCommentRepository $orderCommentRepository
    ) {}

    /**
     * Fetch the payment request and apply it. Returns the Stitch status (completed, pending, cancelled, expired).
     */
    public function syncOrder(Order $order): ?string
    {
        $id = $this->stitch->getPaymentRequestId($order);

        if (! $id || $order->payment?->method !== 'stitch') {
            return null;
        }

        $request = $this->client->getPaymentRequest($id);

        $this->apply($order, $request);

        return $request['status'] ?? null;
    }

    public function apply(Order $order, array $request): void
    {
        if (($request['id'] ?? null) !== $this->stitch->getPaymentRequestId($order)) {
            Log::warning('Stitch: payment request id mismatch', ['order_id' => $order->id]);

            return;
        }

        $status = strtolower((string) ($request['status'] ?? ''));

        if ($status === 'completed') {
            if (
                ($request['amount']['currency'] ?? Stitch::CURRENCY) !== Stitch::CURRENCY
                || ! Stitch::sameAmount($request['amount']['quantity'] ?? -1, $order->grand_total)
            ) {
                Log::warning('Stitch: paid amount does not match order total', [
                    'order_id' => $order->id,
                    'amount' => $request['amount'] ?? null,
                ]);

                return;
            }

            $this->checkout->markPaid($order, 'stitch', [
                'transaction_id' => $request['id'],
                'status' => 'completed',
                'amount' => (float) $request['amount']['quantity'],
                'data' => $request,
            ]);

            return;
        }

        if (in_array($status, ['cancelled', 'expired'], true)) {
            $this->checkout->cancelPending($order);
        }
    }

    /**
     * Record a refund outcome from a webhook as an internal order comment (once per refund and status).
     */
    public function noteRefund(Order $order, string $refundId, string $status, ?string $reason): void
    {
        $key = match ($status) {
            'RefundCompleted' => 'refund-completed',
            'RefundError' => 'refund-error',
            'RefundPaused' => 'refund-paused',
            default => null,
        };

        if (! $key) {
            return;
        }

        $payment = $order->payment;
        $additional = $payment->additional ?? [];
        $flag = $refundId.':'.$status;

        if (! empty($additional['notes'][$flag])) {
            return;
        }

        $this->orderCommentRepository->create([
            'order_id' => $order->id,
            'comment' => trans('stitch::app.comments.'.$key, ['id' => $refundId, 'reason' => $reason ?: 'no reason given']),
            'customer_notified' => 0,
        ]);

        $additional['notes'][$flag] = now()->toIso8601String();
        $payment->additional = $additional;
        $payment->save();
    }
}
