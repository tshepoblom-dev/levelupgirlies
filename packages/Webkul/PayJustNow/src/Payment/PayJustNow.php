<?php

namespace Webkul\PayJustNow\Payment;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Payment\Payment\Payment;
use Webkul\Sales\Contracts\Order;

class PayJustNow extends Payment
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'payjustnow';

    public const CURRENCY = 'ZAR';

    /**
     * Statuses that mean the customer has paid and the order can ship.
     */
    public const PAID_STATUSES = ['PAID', 'PAID_PENDING_CALLBACK'];

    public const CANCELLED_STATUSES = ['CANCELLED_BY_CONSUMER', 'CANCELLED_BY_MERCHANT'];

    public function isAvailable()
    {
        if (
            ! $this->getConfigData('active')
            || ! $this->getConfigData('signing_key')
            || core()->getCurrentCurrencyCode() !== self::CURRENCY
        ) {
            return false;
        }

        $total = (float) ($this->getCart()?->grand_total ?? 0);

        $min = (float) $this->getConfigData('min_order_total');
        $max = (float) $this->getConfigData('max_order_total');

        return $total >= $min && ($max <= 0 || $total <= $max);
    }

    public function getRedirectUrl()
    {
        return route('payjustnow.redirect');
    }

    public function isSandbox(): bool
    {
        return (bool) $this->getConfigData('sandbox');
    }

    /**
     * Checkout token PayJustNow issued for this order.
     */
    public function getCheckoutToken(Order $order): ?string
    {
        return $order->payment?->additional['checkout_token'] ?? null;
    }

    /**
     * Body for POST /create.
     */
    public function buildCheckoutPayload(Order $order): array
    {
        $billing = $order->billing_address;
        $shipping = $order->shipping_address ?? $billing;
        $totalCents = RedirectCheckout::toCents($order->grand_total);

        $items = $order->items->map(fn ($item) => [
            'name' => Str::limit((string) $item->name, 250, ''),
            'sku' => (string) $item->sku,
            'quantity' => (int) $item->qty_ordered,
            'priceCents' => RedirectCheckout::toCents($item->price_incl_tax ?? $item->price),
        ])->values()->all();

        return [
            'requestId' => 'order-'.$order->id,
            'payjustnow' => [
                'merchantOrderReference' => (string) $order->increment_id,
                'orderAmountCents' => $totalCents,
                'orderItems' => $items,
                'orderExpiryMinutes' => $this->getExpiryMinutes(),
                'customer' => [
                    'firstName' => (string) ($billing->first_name ?? $order->customer_first_name),
                    'lastName' => (string) ($billing->last_name ?? $order->customer_last_name),
                    'email' => (string) ($billing->email ?? $order->customer_email),
                    'phoneNumber' => (string) ($billing->phone ?? ''),
                ],
                'billingAddress' => $this->formatAddress($billing),
                'shippingAddress' => $this->formatAddress($shipping),
                'confirmRedirectUrl' => route('payjustnow.return'),
                'cancelRedirectUrl' => route('payjustnow.cancel'),
            ],
            'checkoutTotalCents' => $totalCents,
        ];
    }

    public function getExpiryMinutes(): int
    {
        $minutes = (int) ($this->getConfigData('order_expiry_minutes') ?: 60);

        return max(10, min(7200, $minutes));
    }

    protected function formatAddress($address): array
    {
        $lines = preg_split('/\r\n|\r|\n/', (string) ($address->address ?? ''));

        return [
            'addressLine1' => (string) ($lines[0] ?? ''),
            'addressLine2' => trim(implode(', ', array_slice($lines, 1))),
            'city' => (string) ($address->city ?? ''),
            'province' => (string) ($address->state ?? ''),
            'postalCode' => (string) ($address->postcode ?? ''),
        ];
    }

    public function getImage()
    {
        $url = $this->getConfigData('image');

        if ($url) {
            return Storage::url($url);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="140" height="40" viewBox="0 0 140 40">'
            .'<text x="70" y="26" font-family="Arial,sans-serif" font-size="17" font-weight="700" '
            .'fill="#333" text-anchor="middle">PayJustNow</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
