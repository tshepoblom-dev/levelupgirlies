<?php

namespace Webkul\PayJustNow\Helpers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\PayJustNow\Exceptions\PayJustNowException;
use Webkul\PayJustNow\Payment\PayJustNow;

/**
 * PayJustNow Online Checkout API v2 client.
 *
 * Every request is signed: X-Signature = base64(HMAC-SHA256(body without whitespace, signing key)).
 */
class Client
{
    public const USER_AGENT = 'LevelUpGirlies-Bagisto/1.0';

    public function __construct(protected PayJustNow $payJustNow) {}

    public function checkoutUrl(string $path = ''): string
    {
        $host = $this->payJustNow->isSandbox()
            ? 'https://sandbox-checkout.payjustnow.io/v2'
            : 'https://checkout.payjustnow.io/v2';

        return $host.$path;
    }

    public function installUrl(): string
    {
        return $this->payJustNow->isSandbox()
            ? 'https://install.sandbox-checkout.payjustnow.io/v2'
            : 'https://install.checkout.payjustnow.io/v2';
    }

    public function sign(string $body, ?string $key = null): string
    {
        $key ??= (string) $this->payJustNow->getConfigData('signing_key');

        return base64_encode(hash_hmac('sha256', preg_replace('/\s/', '', $body), $key, true));
    }

    public function verify(string $body, ?string $signature): bool
    {
        return $signature !== null && hash_equals($this->sign($body), $signature);
    }

    public function create(array $payload): array
    {
        return $this->send('post', $this->checkoutUrl('/create'), $payload);
    }

    public function getStatus(string $token): array
    {
        return $this->send('post', $this->checkoutUrl('/getstatus'), ['checkoutToken' => $token]);
    }

    public function cancel(string $token): array
    {
        return $this->send('post', $this->checkoutUrl('/cancel'), ['checkoutToken' => $token]);
    }

    public function refund(array $payload): array
    {
        return $this->send('post', $this->checkoutUrl('/refund'), $payload);
    }

    /**
     * One-time gateway installation. Returns the secret signing key.
     */
    public function install(array $payload): string
    {
        $data = $this->send('post', $this->installUrl(), $payload, signed: false);

        return $data['secretSigningKey'] ?? throw new PayJustNowException('No signing key in install response.');
    }

    /**
     * Change callback URL, alert email or limits after installation.
     */
    public function updateInstallation(array $payload): array
    {
        return $this->send('patch', $this->installUrl(), $payload);
    }

    protected function send(string $method, string $url, array $payload, bool $signed = true): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => self::USER_AGENT,
        ];

        if ($signed) {
            $headers['X-Merchant-Account-ID'] = (string) $this->payJustNow->getConfigData('merchant_account_id');
            $headers['X-Signature'] = $this->sign($body);
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout(30)
                ->withBody($body, 'application/json')
                ->send(strtoupper($method), $url);
        } catch (\Throwable $e) {
            throw new PayJustNowException('PayJustNow request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            $this->logFailure($url, $response);

            throw new PayJustNowException($this->errorMessage($response), $response->status());
        }

        return $response->json() ?? [];
    }

    protected function errorMessage(Response $response): string
    {
        $json = $response->json();

        $message = is_array($json) ? ($json['message'] ?? $json['error'] ?? null) : null;

        return 'PayJustNow returned HTTP '.$response->status().($message ? ': '.(is_string($message) ? $message : json_encode($message)) : '');
    }

    protected function logFailure(string $url, Response $response): void
    {
        // In sandbox, a 401 body contains the signature PayJustNow expected, which helps debug signing.
        Log::warning('PayJustNow API error', [
            'url' => $url,
            'status' => $response->status(),
            'body' => $this->payJustNow->isSandbox() ? $response->body() : mb_substr($response->body(), 0, 500),
        ]);
    }
}
