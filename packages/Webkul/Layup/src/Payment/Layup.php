<?php

namespace Webkul\Layup\Payment;

use Illuminate\Support\Facades\Storage;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Payment\Payment\Payment;
use Webkul\Sales\Contracts\Order;

class Layup extends Payment
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'layup';

    public const CURRENCY = 'ZAR';

    public const SANDBOX_API_URL = 'https://sandbox-api.layup.co.za/v1';

    public function isAvailable()
    {
        if (
            ! $this->getConfigData('active')
            || ! $this->getConfigData('api_key')
            || core()->getCurrentCurrencyCode() !== self::CURRENCY
        ) {
            return false;
        }

        return (float) ($this->getCart()?->grand_total ?? 0) >= (float) $this->getConfigData('min_order_total');
    }

    public function getRedirectUrl()
    {
        return route('layup.redirect');
    }

    public function isSandbox(): bool
    {
        return (bool) $this->getConfigData('sandbox');
    }

    public function getApiUrl(): string
    {
        if ($this->isSandbox()) {
            return self::SANDBOX_API_URL;
        }

        return rtrim((string) ($this->getConfigData('production_api_url') ?: 'https://api.layup.co.za/v1'), '/');
    }

    /**
     * Layup's customer payment page for an order.
     */
    public function getWidgetUrl(string $layupOrderId): string
    {
        $host = $this->isSandbox() ? 'https://shopper-sandbox.layup.co.za' : 'https://shopper.layup.co.za';

        return $host.'/order/'.$layupOrderId.'?'.http_build_query(['notifyUrl' => route('layup.return')]);
    }

    public function getLayupOrderId(Order $order): ?string
    {
        return $order->payment?->additional['layup_order_id'] ?? null;
    }

    /**
     * Body for POST /orders.
     *
     * One summary product line keeps Layup's total exactly equal to the store order total
     * (shipping, tax and discounts included).
     */
    public function buildOrderPayload(Order $order): array
    {
        $minMonths = max(0, (int) $this->getConfigData('min_months'));
        $maxMonths = max($minMonths, 1, (int) ($this->getConfigData('max_months') ?: 3));

        $depositType = $this->getConfigData('deposit_type') ?: 'PERCENTAGE';

        $payload = [
            'reference' => (string) $order->increment_id,
            'name' => core()->getCurrentChannel()->name.' order #'.$order->increment_id,
            'products' => [[
                'name' => 'Order #'.$order->increment_id.' ('.(int) $order->total_qty_ordered.' items)',
                'sku' => 'order-'.$order->id,
                'amount' => RedirectCheckout::toCents($order->grand_total),
            ]],
            'depositType' => $depositType,
            'depositPerc' => (float) ($this->getConfigData('deposit_percentage') ?: 20),
            'endDateMin' => now()->addMonths($minMonths)->toDateString(),
            'endDateMax' => now()->addMonths($maxMonths)->toDateString(),
            'expire' => (int) ($this->getConfigData('expire_minutes') ?: 120),
        ];

        if ($depositType === 'FLAT') {
            $payload['depositAmount'] = min(
                RedirectCheckout::toCents($this->getConfigData('deposit_amount')),
                RedirectCheckout::toCents($order->grand_total)
            );
        }

        return $payload;
    }

    public function getImage()
    {
        $url = $this->getConfigData('image');

        if ($url) {
            return Storage::url($url);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40" viewBox="0 0 120 40">'
            .'<text x="60" y="26" font-family="Arial,sans-serif" font-size="18" font-weight="700" '
            .'fill="#333" text-anchor="middle">Layup</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
