<?php

namespace Webkul\PayJustNow\Console\Commands;

use Illuminate\Console\Command;
use Webkul\PayJustNow\Exceptions\PayJustNowException;
use Webkul\PayJustNow\Helpers\StatusSync;
use Webkul\Sales\Models\Order;

class Sync extends Command
{
    protected $signature = 'payjustnow:sync';

    protected $description = 'Check PayJustNow orders still waiting for payment (fallback for missed callbacks)';

    public function handle(StatusSync $statusSync): int
    {
        $orders = Order::where('status', Order::STATUS_PENDING_PAYMENT)
            ->where('created_at', '<', now()->subMinutes(10))
            ->whereHas('payment', fn ($query) => $query->where('method', 'payjustnow'))
            ->get();

        foreach ($orders as $order) {
            try {
                $status = $statusSync->syncOrder($order, cancelExpired: true);

                $this->line("Order #{$order->increment_id}: ".($status ?? 'no checkout'));
            } catch (PayJustNowException $e) {
                $this->warn("Order #{$order->increment_id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
