<?php

namespace Webkul\PayFlex\Helpers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\PayFlex\Exceptions\PayFlexException;
use Webkul\PayFlex\Payment\PayFlex;

/**
 * PayFlex merchant API client (OAuth client credentials, bearer token cached until shortly before expiry).
 */
class Client
{
    public const USER_AGENT = 'LevelUpGirlies-Bagisto/1.0';

    public function __construct(protected PayFlex $payFlex) {}

    public function authUrl(): string
    {
        return $this->payFlex->isSandbox()
            ? 'https://auth-uat.payflex.co.za/auth/merchant'
            : 'https://auth.payflex.co.za/auth/merchant';
    }

    public function audience(): string
    {
        return $this->payFlex->isSandbox()
            ? 'https://auth-dev.payflex.co.za'
            : 'https://auth-production.payflex.co.za';
    }

    public function apiUrl(string $path = ''): string
    {
        return ($this->payFlex->isSandbox() ? 'https://api.uat.payflex.co.za' : 'https://api.payflex.co.za').$path;
    }

    /**
     * Create a PayFlex order. Returns token, expiryDateTime, redirectUrl and orderId.
     */
    public function createOrder(array $payload): array
    {
        return $this->send('post', '/order', $payload);
    }

    public function getOrder(string $orderId): array
    {
        return $this->send('get', '/order/'.rawurlencode($orderId));
    }

    public function refund(string $orderId, array $payload): array
    {
        return $this->send('post', '/order/'.rawurlencode($orderId).'/refund', $payload);
    }

    /**
     * Account limits ({minimumAmount, maximumAmount}), cached for 6 hours.
     *
     * Never throws: if PayFlex can't be reached, returns [] (no limits known) and retries in 10 minutes,
     * so product pages and checkout don't wait on a failing API.
     */
    public function configuration(): array
    {
        if (! $this->payFlex->hasCredentials()) {
            return [];
        }

        $key = $this->cacheKey('configuration');

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            // Short timeout: this runs while rendering product pages and checkout.
            $configuration = $this->send('get', '/configuration', timeout: 5);

            Cache::put($key, $configuration, now()->addHours(6));
        } catch (PayFlexException $e) {
            Log::warning('PayFlex: could not load configuration', ['error' => $e->getMessage()]);

            $configuration = [];

            Cache::put($key, $configuration, now()->addMinutes(10));
        }

        return $configuration;
    }

    protected function send(string $method, string $path, ?array $payload = null, int $timeout = 30): array
    {
        $url = $this->apiUrl($path);

        $response = $this->authorised(function (string $token) use ($method, $url, $payload, $timeout) {
            $request = Http::withToken($token)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->acceptJson()
                ->timeout($timeout);

            return $method === 'get'
                ? $request->get($url)
                : $request->asJson()->post($url, $payload ?? []);
        }, $timeout);

        return $response->json() ?? [];
    }

    /**
     * Run a request with the cached token; on 401 fetch a new token once and retry.
     */
    protected function authorised(callable $send, int $timeout = 30): Response
    {
        try {
            $response = $send($this->token($timeout));

            if ($response->status() === 401) {
                Cache::forget($this->cacheKey('token'));

                $response = $send($this->token($timeout));
            }
        } catch (PayFlexException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new PayFlexException('PayFlex request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            Log::warning('PayFlex API error', [
                'url' => $response->effectiveUri()?->__toString(),
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 1000),
            ]);

            throw new PayFlexException($this->errorMessage($response), $response->status());
        }

        return $response;
    }

    public function token(int $timeout = 30): string
    {
        $key = $this->cacheKey('token');

        if ($token = Cache::get($key)) {
            return $token;
        }

        try {
            $response = Http::asJson()->acceptJson()->timeout($timeout)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->post($this->authUrl(), [
                    'client_id' => (string) $this->payFlex->getConfigData('client_id'),
                    'client_secret' => (string) $this->payFlex->getConfigData('client_secret'),
                    'audience' => $this->audience(),
                    'grant_type' => 'client_credentials',
                ]);
        } catch (\Throwable $e) {
            throw new PayFlexException('PayFlex token request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful() || ! $response->json('access_token')) {
            Log::warning('PayFlex token error', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

            throw new PayFlexException('Could not get a PayFlex access token (HTTP '.$response->status().')', $response->status());
        }

        Cache::put($key, $response->json('access_token'), max(60, (int) $response->json('expires_in', 3600) - 60));

        return $response->json('access_token');
    }

    protected function cacheKey(string $name): string
    {
        return 'payflex.'.$name.'.'.md5($this->payFlex->getConfigData('client_id').'|'.$this->apiUrl());
    }

    protected function errorMessage(Response $response): string
    {
        $json = $response->json();

        $message = is_array($json)
            ? ($json['message'] ?? $json['errorMessage'] ?? $json['error'] ?? $json['errorCode'] ?? null)
            : null;

        return 'PayFlex returned HTTP '.$response->status().($message ? ': '.(is_string($message) ? $message : json_encode($message)) : '');
    }
}
