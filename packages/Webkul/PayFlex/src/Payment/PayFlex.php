<?php

namespace Webkul\PayFlex\Payment;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\PayFlex\Helpers\Client;
use Webkul\Payment\Payment\Payment;
use Webkul\Sales\Contracts\Order;

class PayFlex extends Payment
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'payflex';

    public const CURRENCY = 'ZAR';

    public const WIDGET_URL = 'https://widgets.payflex.co.za/2.0.3/payflex-widget.min.js';

    /**
     * PayFlex orderStatus values that mean the customer has paid and the order can ship.
     */
    public const PAID_STATUSES = ['Approved'];

    /**
     * PayFlex orderStatus values that mean the order will never be paid.
     */
    public const CANCELLED_STATUSES = ['Declined', 'Abandoned'];

    public function isAvailable()
    {
        if (
            ! $this->getConfigData('active')
            || ! $this->hasCredentials()
            || core()->getCurrentCurrencyCode() !== self::CURRENCY
        ) {
            return false;
        }

        return $this->withinLimits((float) ($this->getCart()?->grand_total ?? 0));
    }

    public function getRedirectUrl()
    {
        return route('payflex.redirect');
    }

    public function isSandbox(): bool
    {
        return (bool) $this->getConfigData('sandbox');
    }

    public function hasCredentials(): bool
    {
        return (bool) $this->getConfigData('client_id') && (bool) $this->getConfigData('client_secret');
    }

    /**
     * Order amount limits in rand: admin overrides first, otherwise what PayFlex allows. 0 = no limit known.
     *
     * @return array{min: float, max: float}
     */
    public function limits(): array
    {
        $min = (float) $this->getConfigData('min_order_total');
        $max = (float) $this->getConfigData('max_order_total');

        if ($min <= 0 || $max <= 0) {
            $remote = app(Client::class)->configuration();

            $min = $min > 0 ? $min : (float) ($remote['minimumAmount'] ?? 0);
            $max = $max > 0 ? $max : (float) ($remote['maximumAmount'] ?? 0);
        }

        return ['min' => $min, 'max' => $max];
    }

    public function withinLimits(float $amount): bool
    {
        ['min' => $min, 'max' => $max] = $this->limits();

        return $amount > 0 && $amount >= $min && ($max <= 0 || $amount <= $max);
    }

    /**
     * Calculator widget script for a product price, or null when PayFlex can't be offered for it.
     */
    public function productWidgetUrl(float $price): ?string
    {
        if (
            ! $this->getConfigData('active')
            || ! $this->getConfigData('product_widget')
            || ! $this->hasCredentials()
            || core()->getCurrentCurrencyCode() !== self::CURRENCY
            || ! $this->withinLimits($price)
        ) {
            return null;
        }

        ['min' => $min, 'max' => $max] = $this->limits();

        return self::WIDGET_URL.'?'.http_build_query(array_filter([
            'type' => 'calculator',
            'min' => $min > 0 ? $min : null,
            'max' => $max > 0 ? $max : null,
            'amount' => self::money($price),
        ], fn ($value) => $value !== null));
    }

    /**
     * PayFlex order id for this store order.
     */
    public function getPayflexOrderId(Order $order): ?string
    {
        return $order->payment?->additional['payflex_order_id'] ?? null;
    }

    /**
     * Secret path segment for the status callback URL. PayFlex callbacks are unsigned, so this keeps
     * strangers from triggering status checks; the status itself always comes from GET /order.
     */
    public function callbackSecret(): string
    {
        return hash_hmac('sha256', 'payflex-callback', (string) config('app.key'));
    }

    /**
     * Body for POST /order.
     */
    public function buildOrderPayload(Order $order): array
    {
        $billing = $order->billing_address;
        $shipping = $order->shipping_address ?? $billing;

        $items = $order->items->map(fn ($item) => [
            'name' => Str::limit((string) $item->name, 250, ''),
            'description' => Str::limit((string) $item->name, 250, ''),
            'sku' => (string) $item->sku,
            'quantity' => (int) $item->qty_ordered,
            'price' => self::money($item->price_incl_tax ?? $item->price),
        ])->values()->all();

        return [
            'amount' => self::money($order->grand_total),
            'consumer' => [
                'phoneNumber' => (string) ($billing->phone ?? ''),
                'givenNames' => (string) ($billing->first_name ?? $order->customer_first_name),
                'surname' => (string) ($billing->last_name ?? $order->customer_last_name),
                'email' => (string) ($billing->email ?? $order->customer_email),
            ],
            'billing' => $this->formatAddress($billing),
            'shipping' => $this->formatAddress($shipping),
            'description' => 'Order #'.$order->increment_id,
            'items' => $items,
            'merchant' => [
                'redirectConfirmUrl' => route('payflex.return'),
                'redirectCancelUrl' => route('payflex.cancel'),
                'statusCallbackUrl' => route('payflex.callback', ['secret' => $this->callbackSecret()]),
            ],
            'merchantReference' => (string) $order->increment_id,
            'taxAmount' => self::money($order->tax_amount),
            'shippingAmount' => self::money($order->shipping_amount),
        ];
    }

    /**
     * PayFlex takes amounts as decimal rand.
     */
    public static function money($amount): float
    {
        return round((float) $amount, 2);
    }

    protected function formatAddress($address): array
    {
        $lines = preg_split('/\r\n|\r|\n/', (string) ($address->address ?? ''));

        return [
            'addressLine1' => (string) ($lines[0] ?? ''),
            'addressLine2' => trim(implode(', ', array_slice($lines, 1))),
            'suburb' => '',
            'city' => (string) ($address->city ?? ''),
            'postcode' => (string) ($address->postcode ?? ''),
            'state' => (string) ($address->state ?? ''),
        ];
    }

    public function getImage()
    {
        $url = $this->getConfigData('image');

        if ($url) {
            return Storage::url($url);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="140" height="40" viewBox="0 0 140 40">'
            .'<text x="70" y="26" font-family="Arial,sans-serif" font-size="18" font-weight="700" '
            .'fill="#2e1a47" text-anchor="middle">PayFlex</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
