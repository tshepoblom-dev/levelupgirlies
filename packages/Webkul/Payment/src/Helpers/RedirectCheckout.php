<?php

namespace Webkul\Payment\Helpers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;
use Webkul\Sales\Transformers\OrderResource;

/**
 * Shared order handling for "redirect to a hosted payment page" gateways.
 *
 * The order is created as "pending payment" before the shopper leaves the site,
 * and only marked paid once the gateway confirms it server-side.
 */
class RedirectCheckout
{
    public function __construct(
        protected OrderRepository $orderRepository,
        protected InvoiceRepository $invoiceRepository,
        protected OrderTransactionRepository $orderTransactionRepository
    ) {}

    /**
     * Create the order for the cart, or reuse the one already created in this session.
     *
     * @throws CouponUsageLimitExceededException
     */
    public function pendingOrder($cart, string $sessionKey): Order
    {
        if ($order = $this->reusableOrder($cart, $sessionKey)) {
            return $order;
        }

        $order = $this->orderRepository->create((new OrderResource($cart))->jsonSerialize());

        $this->orderRepository->updateOrderStatus($order, Order::STATUS_PENDING_PAYMENT);

        session()->put($sessionKey, $order->id);

        return $order->refresh();
    }

    /**
     * Order this session is paying for, if any.
     */
    public function sessionOrder(string $sessionKey): ?Order
    {
        return $this->orderRepository->find(session()->get($sessionKey));
    }

    /**
     * Cancel an order that is still waiting for payment. Returns stock.
     */
    public function cancelPending(?Order $order, array $cancellableStatuses = [Order::STATUS_PENDING_PAYMENT]): bool
    {
        if (! $order || ! in_array($order->status, $cancellableStatuses, true)) {
            return false;
        }

        return (bool) $this->orderRepository->cancel($order);
    }

    /**
     * Invoice the order and record the gateway transaction. Safe to call repeatedly.
     *
     * @param  array{transaction_id: string, status?: string, amount?: float, data?: array}  $transaction
     * @param  array  $payableStatuses  order statuses that may still be marked paid
     */
    public function markPaid(Order $order, string $method, array $transaction, array $payableStatuses = [Order::STATUS_PENDING_PAYMENT]): bool
    {
        $order->refresh();

        if (
            ! in_array($order->status, $payableStatuses, true)
            || ! $order->canInvoice()
            || $this->orderTransactionRepository->findOneWhere([
                'transaction_id' => $transaction['transaction_id'],
                'order_id' => $order->id,
            ])
        ) {
            return false;
        }

        DB::transaction(function () use ($order, $method, $transaction) {
            $invoice = $this->invoiceRepository->create($this->invoiceData($order));

            $this->orderTransactionRepository->create([
                'transaction_id' => $transaction['transaction_id'],
                'status' => $transaction['status'] ?? null,
                'type' => $method,
                'amount' => $transaction['amount'] ?? $order->grand_total,
                'payment_method' => $method,
                'order_id' => $order->id,
                'invoice_id' => $invoice->id,
                'data' => json_encode($transaction['data'] ?? []),
            ]);
        });

        return true;
    }

    /**
     * Shopper is back from the gateway: close the cart and show the success page.
     */
    public function finishReturn(string $sessionKey): RedirectResponse
    {
        $orderId = session()->pull($sessionKey);

        if (! $orderId) {
            return redirect()->route('shop.checkout.cart.index');
        }

        Cart::deActivateCart();

        session()->flash('order_id', $orderId);

        return redirect()->route('shop.checkout.onepage.success');
    }

    /**
     * Shopper cancelled at the gateway: cancel the order, keep the cart so they can retry.
     */
    public function abandon(string $sessionKey, string $message): RedirectResponse
    {
        $this->cancelPending($this->sessionOrder($sessionKey));

        session()->forget($sessionKey);

        session()->flash('error', $message);

        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * Coupon became invalid while creating the order.
     */
    public function couponFailure(): RedirectResponse
    {
        cart()->removeCouponCode();

        Cart::collectTotals();

        session()->flash('error', trans('shop::app.checkout.coupon.usage-limit-exceeded'));

        return redirect()->route('shop.checkout.cart.index');
    }

    public static function toCents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * Reuse the session's order if the shopper reloads the redirect page.
     * If the cart changed since, cancel the stale order so a fresh one is created.
     */
    protected function reusableOrder($cart, string $sessionKey): ?Order
    {
        $order = $this->sessionOrder($sessionKey);

        if (
            ! $order
            || (int) $order->cart_id !== (int) $cart->id
            || $order->status !== Order::STATUS_PENDING_PAYMENT
        ) {
            return null;
        }

        if (abs((float) $order->grand_total - (float) $cart->grand_total) > 0.001) {
            $this->cancelPending($order);

            session()->forget($sessionKey);

            return null;
        }

        return $order;
    }

    protected function invoiceData(Order $order): array
    {
        $data = ['order_id' => $order->id];

        foreach ($order->items as $item) {
            $data['invoice']['items'][$item->id] = $item->qty_to_invoice;
        }

        return $data;
    }
}
