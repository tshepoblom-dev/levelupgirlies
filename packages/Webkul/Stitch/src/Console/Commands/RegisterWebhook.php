<?php

namespace Webkul\Stitch\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Core\Models\CoreConfig;
use Webkul\Stitch\Exceptions\StitchException;
use Webkul\Stitch\Helpers\Client;

class RegisterWebhook extends Command
{
    protected $signature = 'stitch:register-webhook';

    protected $description = 'Subscribe this store to Stitch payment and refund webhooks and save the signing secret';

    public const SECRET_CODE = 'sales.payment_methods.stitch.webhook_secret';

    public function handle(Client $client): int
    {
        $url = route('stitch.webhook');

        $this->info('Webhook URL: '.$url);

        try {
            $result = $client->addWebhook($url, ['payment', 'refund']);
        } catch (StitchException $e) {
            $this->error($e->getMessage());
            $this->line('You can add the endpoint in the Stitch webhook (Svix) portal instead: subscribe '.$url.' to the "payment" and "refund" events, then paste the signing secret (whsec_...) into Admin > Configuration > Sales > Payment Methods > Stitch.');

            return self::FAILURE;
        }

        $secret = $result['secret'] ?? null;

        if (! $secret) {
            $this->warn('Webhook added, but Stitch did not return a signing secret. Copy it from the Stitch webhook portal into the admin settings.');

            return self::SUCCESS;
        }

        CoreConfig::updateOrCreate(
            ['code' => self::SECRET_CODE],
            ['value' => $secret, 'channel_code' => null, 'locale_code' => null]
        );

        $this->info('Webhook registered and signing secret saved.');

        return self::SUCCESS;
    }
}
