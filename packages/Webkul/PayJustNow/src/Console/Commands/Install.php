<?php

namespace Webkul\PayJustNow\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Core\Models\CoreConfig;
use Webkul\PayJustNow\Exceptions\PayJustNowException;
use Webkul\PayJustNow\Helpers\Client;
use Webkul\PayJustNow\Payment\PayJustNow;
use Webkul\Payment\Helpers\RedirectCheckout;

class Install extends Command
{
    protected $signature = 'payjustnow:install {--update : Update callback URL, alert email and limits of an existing installation}';

    protected $description = 'Register this store with PayJustNow (callback URL and limits) and save the signing key';

    public const SIGNING_KEY_CODE = 'sales.payment_methods.payjustnow.signing_key';

    public function handle(Client $client, PayJustNow $payJustNow): int
    {
        $payload = array_filter([
            'checkoutStatusCallbackUrl' => route('payjustnow.callback'),
            'callbackFailuresEmail' => $payJustNow->getConfigData('callback_failures_email') ?: null,
            'minimumCheckoutAmountCents' => RedirectCheckout::toCents($payJustNow->getConfigData('min_order_total')) ?: null,
            'maximumCheckoutAmountCents' => RedirectCheckout::toCents($payJustNow->getConfigData('max_order_total')) ?: null,
        ], fn ($value) => $value !== null);

        $this->info('Environment: '.($payJustNow->isSandbox() ? 'sandbox' : 'PRODUCTION'));
        $this->info('Callback URL: '.$payload['checkoutStatusCallbackUrl']);

        try {
            if ($this->option('update')) {
                $response = $client->updateInstallation($payload);

                $key = $response['signingKey'] ?? $response['secretSigningKey'] ?? null;
            } else {
                $key = $client->install(array_merge([
                    'merchantAccountId' => (string) $payJustNow->getConfigData('merchant_account_id'),
                    'merchantAccountApiKey' => (string) $payJustNow->getConfigData('api_key'),
                ], $payload));
            }
        } catch (PayJustNowException $e) {
            $this->error($e->getMessage());

            if (! $this->option('update') && $e->getCode() === 403) {
                $this->line('PayJustNow only allows the first install once. Use --update to change settings.');
            }

            return self::FAILURE;
        }

        if ($key) {
            CoreConfig::updateOrCreate(
                ['code' => self::SIGNING_KEY_CODE],
                ['value' => $key, 'channel_code' => null, 'locale_code' => null]
            );

            $this->info('Signing key saved.');
        }

        $this->info('PayJustNow '.($this->option('update') ? 'installation updated.' : 'installed.'));

        return self::SUCCESS;
    }
}
