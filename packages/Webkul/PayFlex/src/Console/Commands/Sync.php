<?php

namespace Webkul\PayFlex\Console\Commands;

use Illuminate\Console\Command;
use Webkul\PayFlex\Exceptions\PayFlexException;
use Webkul\PayFlex\Helpers\StatusSync;
use Webkul\PayFlex\Payment\PayFlex;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;

class Sync extends Command
{
    protected $signature = 'payflex:sync';

    protected $description = 'Check PayFlex orders still waiting for payment (fallback for missed callbacks)';

    public function handle(StatusSync $statusSync, PayFlex $payFlex, RedirectCheckout $checkout): int
    {
        $orders = Order::where('status', Order::STATUS_PENDING_PAYMENT)
            ->where('created_at', '<', now()->subMinutes(10))
            ->whereHas('payment', fn ($query) => $query->where('method', 'payflex'))
            ->get();

        foreach ($orders as $order) {
            // The shopper never reached PayFlex (order creation failed or the tab was closed).
            if (! $payFlex->getPayflexOrderId($order)) {
                if ($order->created_at->lt(now()->subHours(2))) {
                    $checkout->cancelPending($order);

                    $this->line("Order #{$order->increment_id}: no PayFlex order, cancelled");
                }

                continue;
            }

            try {
                $status = $statusSync->syncOrder($order);

                $this->line("Order #{$order->increment_id}: ".($status ?? 'unknown'));
            } catch (PayFlexException $e) {
                $this->warn("Order #{$order->increment_id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
