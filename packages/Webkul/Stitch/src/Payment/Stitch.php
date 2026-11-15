<?php

namespace Webkul\Stitch\Payment;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Payment\Payment\Payment;
use Webkul\Sales\Contracts\Order;

class Stitch extends Payment
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'stitch';

    public const CURRENCY = 'ZAR';

    public function isAvailable()
    {
        if (
            ! $this->getConfigData('active')
            || ! $this->getConfigData('client_id')
            || ! $this->getConfigData('client_secret')
            || core()->getCurrentCurrencyCode() !== self::CURRENCY
        ) {
            return false;
        }

        $min = max(1, (float) $this->getConfigData('min_order_total'));

        return (float) ($this->getCart()?->grand_total ?? 0) >= $min;
    }

    public function getRedirectUrl()
    {
        return route('stitch.redirect');
    }

    public function getPaymentRequestId(Order $order): ?string
    {
        return $order->payment?->additional['stitch_payment_request_id'] ?? null;
    }

    /**
     * Stitch-hosted payment page, with where to send the shopper afterwards.
     */
    public function getHostedUrl(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([
            'redirect_uri' => route('stitch.return'),
            'failure_redirect_uri' => route('stitch.cancel'),
        ]);
    }

    /**
     * Stitch money amounts are decimals in rand, e.g. 123.45.
     */
    public static function money($amount): array
    {
        return ['currency' => self::CURRENCY, 'quantity' => round((float) $amount, 2)];
    }

    public static function sameAmount($stitchQuantity, $orderAmount): bool
    {
        return (int) round((float) $stitchQuantity * 100) === (int) round((float) $orderAmount * 100);
    }

    /**
     * Body for POST /v2/payment-requests.
     */
    public function buildPaymentRequest(Order $order): array
    {
        $billing = $order->billing_address;
        $shipping = $order->shipping_address;

        $eft = [
            'enabled' => true,
            'payerReference' => $this->statementReference(),
            'beneficiaryReference' => Str::limit('Order '.$order->increment_id, 20, ''),
        ];

        $merchantId = trim((string) $this->getConfigData('merchant_id'));

        if ($merchantId === '' && $this->getConfigData('beneficiary_account_number')) {
            $eft['beneficiary'] = [
                'name' => Str::limit((string) $this->getConfigData('beneficiary_name'), 20, ''),
                'bank' => (string) $this->getConfigData('beneficiary_bank'),
                'accountNumber' => preg_replace('/\D/', '', (string) $this->getConfigData('beneficiary_account_number')),
            ];
        }

        $payload = [
            'amount' => self::money($order->grand_total),
            'externalReference' => 'order-'.$order->id,
            'expireAt' => now()->utc()->addMinutes($this->getExpiryMinutes())->format('Y-m-d\TH:i:s\Z'),
            'payer' => array_filter([
                'identifier' => $order->customer_id ? 'customer-'.$order->customer_id : 'guest-order-'.$order->id,
                'fullName' => trim(($billing->first_name ?? $order->customer_first_name).' '.($billing->last_name ?? $order->customer_last_name)),
                'email' => $billing->email ?? $order->customer_email,
                'mobileNumber' => $billing->phone ?? null,
            ]),
            'metadata' => [
                // Stitch requires nested objects to be JSON strings.
                'billingAddress' => json_encode($this->formatAddress($billing)),
                'shippingAddress' => json_encode($this->formatAddress($shipping ?? $billing)),
                'deliveryMethod' => $shipping ? 'delivery' : 'digital',
            ],
            'paymentMethods' => [
                'eft' => $eft,
                'card' => ['enabled' => (bool) $this->getConfigData('enable_card')],
            ],
        ];

        if ($merchantId !== '') {
            $payload['merchantId'] = $merchantId;
        }

        return $payload;
    }

    public function getExpiryMinutes(): int
    {
        return max(10, (int) ($this->getConfigData('expiry_minutes') ?: 60));
    }

    protected function statementReference(): string
    {
        $reference = trim((string) $this->getConfigData('statement_reference'));

        if ($reference === '') {
            $reference = (string) core()->getCurrentChannel()->name;
        }

        return Str::limit(preg_replace('/[^A-Za-z0-9 ]/', '', $reference) ?: 'Online order', 12, '');
    }

    protected function formatAddress($address): array
    {
        if (! $address) {
            return [];
        }

        return [
            'address' => (string) $address->address,
            'city' => (string) $address->city,
            'state' => (string) $address->state,
            'postcode' => (string) $address->postcode,
            'country' => (string) $address->country,
        ];
    }

    public function getImage()
    {
        $url = $this->getConfigData('image');

        if ($url) {
            return Storage::url($url);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="140" height="40" viewBox="0 0 140 40">'
            .'<text x="70" y="26" font-family="Arial,sans-serif" font-size="16" font-weight="700" '
            .'fill="#333" text-anchor="middle">Pay by Bank</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
