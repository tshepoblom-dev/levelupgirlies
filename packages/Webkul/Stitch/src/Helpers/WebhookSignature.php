<?php

namespace Webkul\Stitch\Helpers;

/**
 * Verifies Stitch webhooks, which are delivered and signed by Svix.
 *
 * signature = base64(HMAC-SHA256("{svix-id}.{svix-timestamp}.{raw body}", base64_decode(secret without "whsec_")))
 * The svix-signature header holds one or more space-separated "v1,<signature>" values.
 */
class WebhookSignature
{
    public const TOLERANCE_SECONDS = 300;

    public static function sign(string $id, string $timestamp, string $body, string $secret): string
    {
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret);

        return base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));
    }

    public static function verify(string $body, ?string $id, ?string $timestamp, ?string $signatureHeader, string $secret, ?int $now = null): bool
    {
        if (! $id || ! $timestamp || ! $signatureHeader || $secret === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = self::sign($id, $timestamp, $body, $secret);

        foreach (explode(' ', trim($signatureHeader)) as $versioned) {
            [$version, $signature] = array_pad(explode(',', $versioned, 2), 2, '');

            if ($version === 'v1' && hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
