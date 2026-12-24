<?php

namespace Modules\Developers\Support;

/**
 * The one rule for webhook URLs, used when a webhook is saved and again
 * before every send: http(s) only, and the host must resolve to public
 * addresses, so a webhook cannot be used to reach the server's own network.
 * Private and local addresses are allowed on local development.
 */
class WebhookUrl
{
    public const NOT_A_URL = 'Enter a full URL that starts with http:// or https://.';

    public const NOT_FOUND = 'Could not find this address. Check the URL.';

    public const PRIVATE = 'This URL points to a private or local address. Use a public URL, for example from webhook.site or ngrok.';

    /** What is wrong with the URL in plain words, or null when it can be used. */
    public static function problem(string $url): ?string
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return self::NOT_A_URL;
        }

        if (app()->environment('local', 'testing') && ! self::$strict) {
            return null;
        }

        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            return self::NOT_FOUND;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return self::PRIVATE;
            }
        }

        return null;
    }

    /** Laravel validation rule: 'url' => ['required', WebhookUrl::rule()]. */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $problem = self::problem((string) $value);
            if ($problem !== null) {
                $fail($problem);
            }
        };
    }

    /** IPv4 addresses of a host name. */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        return gethostbynamel($host) ?: [];
    }

    /** Tests only: check as on a live server, with a fake DNS lookup. */
    public static bool $strict = false;

    /** @var (\Closure(string): array<int, string>)|null */
    public static ?\Closure $resolver = null;
}
