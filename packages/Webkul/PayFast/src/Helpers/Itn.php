<?php

namespace Webkul\PayFast\Helpers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\PayFast\Payment\PayFast;
use Webkul\Payment\Helpers\RedirectCheckout;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;

/**
 * Handles PayFast Instant Transaction Notifications (ITN).
 *
 * The ITN is the only trusted signal that a payment went through; the browser return is not.
 */
class Itn
{
    public function __construct(
        protected PayFast $payFast,
        protected OrderRepository $orderRepository,
        protected RedirectCheckout $checkout
    ) {}

    /**
     * Validate and apply an ITN. Returns true if the notification was accepted.
     */
    public function process(array $data, ?string $ip = null): bool
    {
        $order = $this->orderRepository->find($data['m_payment_id'] ?? null);

        if (! $order || $order->payment?->method !== 'payfast') {
            return $this->reject('Order not found or not a PayFast order', $data);
        }

        if (($data['merchant_id'] ?? null) !== (string) $this->payFast->getConfigData('merchant_id')) {
            return $this->reject('Merchant ID mismatch', $data);
        }

        if (! $this->isValidSignature($data)) {
            return $this->reject('Invalid signature', $data);
        }

        if ($this->payFast->getConfigData('validate_ip') && ! $this->isValidIp($ip)) {
            return $this->reject('Request did not come from a PayFast server ('.$ip.')', $data);
        }

        if (! $this->isValidAmount($data, $order)) {
            return $this->reject('Amount mismatch', $data);
        }

        if (! $this->isConfirmedByPayFast($data)) {
            return $this->reject('PayFast server validation failed', $data);
        }

        match ($data['payment_status'] ?? null) {
            'COMPLETE' => $this->completeOrder($order, $data),
            'CANCELLED', 'FAILED' => $this->cancelOrder($order),
            default => null,
        };

        return true;
    }

    public function isValidSignature(array $data): bool
    {
        $expected = $this->payFast->generateSignature($data, $this->payFast->getPassphrase(), false);

        return hash_equals($expected, (string) ($data['signature'] ?? ''));
    }

    public function isValidIp(?string $ip): bool
    {
        if (! $ip) {
            return false;
        }

        foreach (PayFast::VALID_HOSTS as $host) {
            if (in_array($ip, gethostbynamel($host) ?: [], true)) {
                return true;
            }
        }

        return false;
    }

    public function isValidAmount(array $data, Order $order): bool
    {
        return abs((float) ($data['amount_gross'] ?? 0) - (float) $order->grand_total) <= 0.01;
    }

    /**
     * Ask PayFast to confirm it really sent this notification.
     */
    public function isConfirmedByPayFast(array $data): bool
    {
        try {
            $response = Http::timeout(15)
                ->withBody($this->payFast->buildParamString($data, false), 'application/x-www-form-urlencoded')
                ->post($this->payFast->getValidateUrl());

            return $response->successful() && trim($response->body()) === 'VALID';
        } catch (\Throwable $e) {
            Log::warning('PayFast ITN: validation request failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    protected function completeOrder(Order $order, array $data): void
    {
        $this->checkout->markPaid($order, 'payfast', [
            'transaction_id' => $data['pf_payment_id'] ?? '',
            'status' => $data['payment_status'],
            'amount' => $data['amount_gross'] ?? $order->grand_total,
            'data' => $data,
        ]);
    }

    protected function cancelOrder(Order $order): void
    {
        $this->checkout->cancelPending($order);
    }

    protected function reject(string $reason, array $data): bool
    {
        Log::warning('PayFast ITN rejected: '.$reason, [
            'm_payment_id' => $data['m_payment_id'] ?? null,
            'pf_payment_id' => $data['pf_payment_id'] ?? null,
        ]);

        return false;
    }
}
