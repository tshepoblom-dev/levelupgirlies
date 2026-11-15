<?php

namespace Webkul\Stitch\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Sales\Models\Order;
use Webkul\Stitch\Exceptions\StitchException;
use Webkul\Stitch\Helpers\StatusSync;

class Sync extends Command
{
    protected $signature = 'stitch:sync';

    protected $description = 'Check Stitch orders still waiting for payment (fallback for missed webhooks)';

    public function handle(StatusSync $statusSync): int
    {
        $orders = Order::where('status', Order::STATUS_PENDING_PAYMENT)
            ->where('created_at', '<', now()->subMinutes(10))
            ->whereHas('payment', fn ($query) => $query->where('method', 'stitch'))
            ->get();

        foreach ($orders as $order) {
            try {
                $status = $statusSync->syncOrder($order);

                $this->line("Order #{$order->increment_id}: ".($status ?? 'no payment request'));
            } catch (StitchException $e) {
                $this->warn("Order #{$order->increment_id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
