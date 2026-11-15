<?php

namespace Webkul\Layup\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Layup\Exceptions\LayupException;
use Webkul\Layup\Helpers\StateSync;
use Webkul\Sales\Models\Order;

class Sync extends Command
{
    protected $signature = 'layup:sync';

    protected $description = 'Check open Layup lay-bys and update their orders (fallback for missed webhooks)';

    public function handle(StateSync $stateSync): int
    {
        $orders = Order::whereIn('status', StateSync::OPEN_STATUSES)
            ->whereHas('payment', fn ($query) => $query->where('method', 'layup'))
            ->get();

        foreach ($orders as $order) {
            try {
                $state = $stateSync->syncOrder($order);

                $this->line("Order #{$order->increment_id}: ".($state ?? 'no Layup order'));
            } catch (LayupException $e) {
                $this->warn("Order #{$order->increment_id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
