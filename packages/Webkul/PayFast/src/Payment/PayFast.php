<?php

namespace Webkul\PayFast\Payment;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Payment\Payment\Payment;
use Webkul\Sales\Contracts\Order;

class PayFast extends Payment
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'payfast';

    /**
     * PayFast only accepts South African Rand.
     */
    public const CURRENCY = 'ZAR';

    /**
     * Hosts PayFast sends ITNs from.
     */
    public const VALID_HOSTS = [
        'www.payfast.co.za',
        'sandbox.payfast.co.za',
        'w1w.payfast.co.za',
        'w2w.payfast.co.za',
    ];

    /**
     * Only offer PayFast when it is enabled and the shopper is paying in ZAR.
     */
    public function isAvailable()
    {
        return (bool) $this->getConfigData('active')
            && core()->getCurrentCurrencyCode() === self::CURRENCY;
    }

    /**
     * Route the checkout sends the shopper to after placing the order.
     */
    public function getRedirectUrl()
    {
        return route('payfast.redirect');
    }

    /**
     * PayFast payment page URL.
     */
    public function getProcessUrl(): string
    {
        return 'https://'.$this->getHost().'/eng/process';
    }

    /**
     * PayFast server-side ITN validation URL.
     */
    public function getValidateUrl(): string
    {
        return 'https://'.$this->getHost().'/eng/query/validate';
    }

    protected function getHost(): string
    {
        return $this->getConfigData('sandbox') ? 'sandbox.payfast.co.za' : 'www.payfast.co.za';
    }

    public function getPassphrase(): ?string
    {
        $passphrase = trim((string) $this->getConfigData('passphrase'));

        return $passphrase !== '' ? $passphrase : null;
    }

    /**
     * Signed form fields for the PayFast payment page.
     *
     * The key order matters: PayFast builds the signature in this exact order.
     */
    public function getFormFields(Order $order): array
    {
        $billing = $order->billing_address;

        $fields = [
            'merchant_id' => $this->getConfigData('merchant_id'),
            'merchant_key' => $this->getConfigData('merchant_key'),
            'return_url' => route('payfast.return'),
            'cancel_url' => route('payfast.cancel'),
            'notify_url' => route('payfast.notify'),
            'name_first' => Str::limit((string) ($billing->first_name ?? $order->customer_first_name), 100, ''),
            'name_last' => Str::limit((string) ($billing->last_name ?? $order->customer_last_name), 100, ''),
            'email_address' => Str::limit((string) ($billing->email ?? $order->customer_email), 100, ''),
            'm_payment_id' => (string) $order->id,
            'amount' => $this->formatAmount($order->grand_total),
            'item_name' => Str::limit(core()->getCurrentChannel()->name.' Order #'.$order->increment_id, 100, ''),
        ];

        $fields = $this->removeEmpty($fields);

        $fields['signature'] = $this->generateSignature($fields, $this->getPassphrase());

        return $fields;
    }

    /**
     * PayFast signature: md5 of the url-encoded fields (in order) plus the passphrase.
     *
     * Outgoing payment data drops empty fields; ITN data must keep every posted field.
     */
    public function generateSignature(array $data, ?string $passphrase = null, bool $skipEmpty = true): string
    {
        $string = $this->buildParamString($data, $skipEmpty);

        if ($passphrase !== null && $passphrase !== '') {
            $string .= '&passphrase='.urlencode(trim($passphrase));
        }

        return md5($string);
    }

    /**
     * Url-encoded "key=value&..." string of the fields, without the signature.
     */
    public function buildParamString(array $data, bool $skipEmpty = true): string
    {
        unset($data['signature']);

        if ($skipEmpty) {
            $data = $this->removeEmpty($data);
        }

        $pairs = [];

        foreach ($data as $key => $value) {
            $pairs[] = $key.'='.urlencode(trim((string) $value));
        }

        return implode('&', $pairs);
    }

    public function formatAmount($amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    protected function removeEmpty(array $data): array
    {
        return array_filter($data, fn ($value) => $value !== null && trim((string) $value) !== '');
    }

    /**
     * Payment method logo uploaded in admin, or a plain text badge so checkout never shows a broken image.
     */
    public function getImage()
    {
        $url = $this->getConfigData('image');

        if ($url) {
            return Storage::url($url);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40" viewBox="0 0 120 40">'
            .'<text x="60" y="26" font-family="Arial,sans-serif" font-size="18" font-weight="700" '
            .'fill="#333" text-anchor="middle">PayFast</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
