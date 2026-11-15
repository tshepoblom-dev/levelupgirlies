<?php

namespace Webkul\Layup\Helpers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Layup\Exceptions\LayupException;
use Webkul\Layup\Payment\Layup;

/**
 * Layup API v1 client. Auth is an "apikey" header; amounts are in cents.
 */
class Client
{
    public function __construct(protected Layup $layup) {}

    public function createOrder(array $payload): array
    {
        return $this->send('post', '/orders', $payload);
    }

    public function getOrder(string $layupOrderId): array
    {
        return $this->send('get', '/orders/'.rawurlencode($layupOrderId));
    }

    protected function send(string $method, string $path, ?array $payload = null): array
    {
        $url = $this->layup->getApiUrl().$path;

        try {
            $request = Http::withHeaders([
                'apikey' => (string) $this->layup->getConfigData('api_key'),
                'Accept' => 'application/json',
            ])->timeout(30);

            $response = $method === 'get'
                ? $request->get($url)
                : $request->asJson()->post($url, $payload ?? []);
        } catch (\Throwable $e) {
            throw new LayupException('Layup request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            Log::warning('Layup API error', [
                'url' => $url,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 1000),
            ]);

            throw new LayupException('Layup returned HTTP '.$response->status(), $response->status());
        }

        return $response->json() ?? [];
    }
}
