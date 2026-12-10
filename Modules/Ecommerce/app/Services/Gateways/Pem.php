<?php

namespace Modules\Ecommerce\Services\Gateways;

/**
 * Normalises RSA keys pasted by merchants (full PEM block, or just the base64 body
 * copied from a gateway dashboard) and checks that OpenSSL can load them.
 */
final class Pem
{
    public static function publicKey(?string $raw): ?string
    {
        foreach (self::candidates($raw, ['PUBLIC KEY', 'RSA PUBLIC KEY']) as $pem) {
            if (@openssl_pkey_get_public($pem)) {
                return $pem;
            }
        }

        return null;
    }

    public static function privateKey(?string $raw): ?string
    {
        foreach (self::candidates($raw, ['PRIVATE KEY', 'RSA PRIVATE KEY']) as $pem) {
            if (@openssl_pkey_get_private($pem)) {
                return $pem;
            }
        }

        return null;
    }

    /** @return string[] the key as given when it is already PEM, else wrapped in each label */
    private static function candidates(?string $raw, array $labels): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }
        if (str_contains($raw, '-----BEGIN')) {
            return [$raw];
        }
        $body = chunk_split(preg_replace('/\s+/', '', $raw), 64, "\n");

        return array_map(fn ($l) => "-----BEGIN {$l}-----\n{$body}-----END {$l}-----", $labels);
    }
}
