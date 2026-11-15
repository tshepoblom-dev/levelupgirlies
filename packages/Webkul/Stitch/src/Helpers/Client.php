<?php

namespace Webkul\Stitch\Helpers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Stitch\Exceptions\StitchException;
use Webkul\Stitch\Payment\Stitch;

/**
 * Stitch API client.
 *
 * Payment requests use the REST v2 API; refunds and webhook setup use GraphQL.
 * Test and live share the same URLs: the client credentials decide the mode.
 */
class Client
{
    public const TOKEN_URL = 'https://secure.stitch.money/connect/token';

    public const REST_URL = 'https://api.stitch.money/v2';

    public const GRAPHQL_URL = 'https://api.stitch.money/graphql';

    public const SCOPE_PAYMENTS = 'client_paymentrequest';

    public const SCOPE_REFUNDS = 'client_refund';

    public const SCOPE_WEBHOOKS = 'client_webhook_manage';

    public function __construct(protected Stitch $stitch) {}

    public function createPaymentRequest(array $payload): array
    {
        return $this->rest('post', '/payment-requests', $payload);
    }

    public function getPaymentRequest(string $id): array
    {
        return $this->rest('get', '/payment-requests/'.rawurlencode($id));
    }

    public function cancelPaymentRequest(string $id, string $reason = 'cancelled_by_customer'): array
    {
        return $this->rest('post', '/payment-requests/'.rawurlencode($id).'/cancel', ['reason' => $reason]);
    }

    /**
     * Start a refund. Returns the Stitch refund id. The outcome arrives later by webhook.
     */
    public function refund(array $variables): string
    {
        $data = $this->graphql(<<<'GRAPHQL'
            mutation CreateRefund(
                $amount: MoneyInput!, $reason: RefundReason!, $nonce: String!, $clearingType: ClearingType!,
                $beneficiaryReference: String!, $paymentRequestId: ID!, $externalReference: String
            ) {
                clientRefundInitiate(input: {
                    amount: $amount, reason: $reason, nonce: $nonce, clearingType: $clearingType,
                    beneficiaryReference: $beneficiaryReference, paymentRequestId: $paymentRequestId,
                    externalReference: $externalReference
                }) {
                    refund { id }
                }
            }
            GRAPHQL, $variables, self::SCOPE_REFUNDS);

        return $data['clientRefundInitiate']['refund']['id']
            ?? throw new StitchException('No refund id in Stitch response.');
    }

    /**
     * Subscribe a URL to webhook events. Returns the raw mutation result (it should include the signing secret).
     */
    public function addWebhook(string $url, array $filterTypes): array
    {
        $mutation = sprintf(
            'mutation { clientWebhookAdd(input: {url: %s, filterTypes: %s}) { url filterTypes secret } }',
            json_encode($url, JSON_UNESCAPED_SLASHES),
            json_encode(array_values($filterTypes))
        );

        return $this->graphql($mutation, [], self::SCOPE_WEBHOOKS)['clientWebhookAdd'] ?? [];
    }

    public function graphql(string $query, array $variables, string $scope): array
    {
        $response = $this->authorised($scope, fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout(30)
            ->post(self::GRAPHQL_URL, ['query' => $query, 'variables' => (object) $variables]));

        $json = $response->json() ?? [];

        if (! empty($json['errors'])) {
            $error = $json['errors'][0];
            $code = $error['extensions']['code'] ?? null;

            throw new StitchException(trim(($code ? $code.': ' : '').($error['message'] ?? 'Unknown Stitch error')));
        }

        return $json['data'] ?? [];
    }

    protected function rest(string $method, string $path, ?array $payload = null): array
    {
        $response = $this->authorised(self::SCOPE_PAYMENTS, function (string $token) use ($method, $path, $payload) {
            $request = Http::withToken($token)->acceptJson()->timeout(30);

            return $method === 'get'
                ? $request->get(self::REST_URL.$path)
                : $request->asJson()->post(self::REST_URL.$path, $payload ?? []);
        });

        return $response->json() ?? [];
    }

    /**
     * Run a request with a cached client token; on 401 refresh the token once and retry.
     */
    protected function authorised(string $scope, callable $send): Response
    {
        try {
            $response = $send($this->token($scope));

            if ($response->status() === 401) {
                Cache::forget($this->tokenCacheKey($scope));

                $response = $send($this->token($scope));
            }
        } catch (StitchException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new StitchException('Stitch request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            Log::warning('Stitch API error', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 1000),
            ]);

            $json = $response->json();

            $detail = is_array($json) ? ($json['detail'] ?? $json['errors'][0]['message'] ?? $json['title'] ?? null) : null;

            throw new StitchException('Stitch returned HTTP '.$response->status().($detail ? ': '.$detail : ''), $response->status());
        }

        return $response;
    }

    /**
     * Client-credentials token for one scope, cached until shortly before it expires.
     */
    public function token(string $scope): string
    {
        $key = $this->tokenCacheKey($scope);

        if ($token = Cache::get($key)) {
            return $token;
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::TOKEN_URL, [
            'grant_type' => 'client_credentials',
            'client_id' => (string) $this->stitch->getConfigData('client_id'),
            'client_secret' => (string) $this->stitch->getConfigData('client_secret'),
            'scope' => $scope,
            'audience' => self::TOKEN_URL,
        ]);

        if (! $response->successful() || ! $response->json('access_token')) {
            Log::warning('Stitch token error', ['scope' => $scope, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

            $error = $response->json('error');

            throw new StitchException('Could not get a Stitch token for '.$scope.($error ? ' ('.$error.')' : ''), $response->status());
        }

        Cache::put($key, $response->json('access_token'), max(60, (int) $response->json('expires_in', 3600) - 60));

        return $response->json('access_token');
    }

    protected function tokenCacheKey(string $scope): string
    {
        return 'stitch.token.'.md5($this->stitch->getConfigData('client_id').'|'.$scope);
    }
}
