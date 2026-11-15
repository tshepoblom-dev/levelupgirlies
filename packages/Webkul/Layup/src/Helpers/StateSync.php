<?php

namespace Webkul\Layup\Helpers;

use Illuminate\Support\Facades\Log;
use Webkul\Layup\Payment\Layup;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Sales\Repositories\OrderRepository;

/**
 * Brings a store order in line with its Layup lay-by.
 *
 * Layup webhooks are unsigned, so the state always comes from our own API call.
 *
 *  PARTIAL   deposit outstanding         -> stays "Pending Payment"
 *  PLACED    deposit paid, lay-by active -> "Pending" + note to hold stock
 *  COMPLETED fully paid                  -> invoice, "Processing" (ship it)
 *  CANCELLED / EXPIRED                   -> cancelled, stock returned
 *  SUSPENDED payments paused             -> note only
 */
class StateSync
{
    /**
     * Store order statuses a Layup order can still be in while the lay-by runs.
     */
    public const OPEN_STATUSES = [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PENDING];

    public function __construct(
        protected Client $client,
        protected Layup $layup,
        protected RedirectCheckout $checkout,
        protected OrderRepository $orderRepository,
        protected OrderCommentRepository $orderCommentRepository
    ) {}

    /**
     * Fetch the Layup order and apply its state. Returns the Layup state.
     */
    public function syncOrder(Order $order): ?string
    {
        $layupOrderId = $this->layup->getLayupOrderId($order);

        if (! $layupOrderId || $order->payment?->method !== 'layup') {
            return null;
        }

        $layupOrder = $this->client->getOrder($layupOrderId);

        $this->apply($order, $layupOrder);

        return $layupOrder['state'] ?? null;
    }

    public function apply(Order $order, array $layupOrder): void
    {
        if (($layupOrder['_id'] ?? null) !== $this->layup->getLayupOrderId($order)) {
            Log::warning('Layup: order id mismatch', ['order_id' => $order->id]);

            return;
        }

        match ($layupOrder['state'] ?? null) {
            'PLACED' => $this->depositPaid($order),
            'COMPLETED' => $this->completed($order, $layupOrder),
            'CANCELLED', 'EXPIRED' => $this->checkout->cancelPending($order, self::OPEN_STATUSES),
            'SUSPENDED' => $this->noteOnce($order, 'suspended', trans('layup::app.comments.suspended')),
            default => null,
        };
    }

    protected function depositPaid(Order $order): void
    {
        if ($order->status === Order::STATUS_PENDING_PAYMENT) {
            $this->orderRepository->updateOrderStatus($order, Order::STATUS_PENDING);
        }

        $this->noteOnce($order, 'deposit_paid', trans('layup::app.comments.deposit-paid'));
    }

    protected function completed(Order $order, array $layupOrder): void
    {
        $paidCents = array_sum(array_map(
            fn ($product) => (int) ($product['amount'] ?? 0),
            $layupOrder['products'] ?? []
        ));

        if ($paidCents !== RedirectCheckout::toCents($order->grand_total)) {
            Log::warning('Layup: completed amount does not match order total', [
                'order_id' => $order->id,
                'layup_cents' => $paidCents,
            ]);

            return;
        }

        $this->checkout->markPaid($order, 'layup', [
            'transaction_id' => $layupOrder['_id'],
            'status' => 'COMPLETED',
            'amount' => $paidCents / 100,
            'data' => $layupOrder,
        ], self::OPEN_STATUSES);
    }

    /**
     * Add an internal order comment, once per event.
     */
    protected function noteOnce(Order $order, string $flag, string $comment): void
    {
        $payment = $order->payment;
        $additional = $payment->additional ?? [];

        if (! empty($additional['notes'][$flag])) {
            return;
        }

        $this->orderCommentRepository->create([
            'order_id' => $order->id,
            'comment' => $comment,
            'customer_notified' => 0,
        ]);

        $additional['notes'][$flag] = now()->toIso8601String();
        $payment->additional = $additional;
        $payment->save();
    }
}
