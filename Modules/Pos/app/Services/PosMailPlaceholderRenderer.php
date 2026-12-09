<?php

namespace Modules\Pos\Services;

use Modules\Business\Models\Business;
use Modules\Mail\Services\BusinessMailConfig;

/**
 * Fills {{tokens}} in a template-based subject/body at send time. The customer is
 * looked up by the recipient email; when unknown, name tokens fall back to a
 * friendly generic value so the mail never goes out with a raw {{token}}.
 */
class PosMailPlaceholderRenderer
{
    public function __construct(
        private readonly BusinessMailConfig $config,
        private readonly PosMailRecipientService $recipients,
    ) {}

    public function render(Business $business, string $text, ?string $toEmail = null): string
    {
        if (! str_contains($text, '{{')) {
            return $text;
        }

        // Customer first, then HR staff / business users, so a staff notice can greet by name too.
        $fullName  = filled($toEmail) ? (string) $this->recipients->nameForEmail($business, $toEmail) : '';
        $firstName = $fullName !== '' ? strtok($fullName, ' ') : '';

        $settings = $this->config->get($business);

        $values = [
            'customer_name'  => $fullName !== '' ? $fullName : 'Valued Customer',
            'first_name'     => $firstName !== '' ? $firstName : 'there',
            'business_name'  => $settings['from_name'] ?: $business->name,
            'business_email' => $settings['from_address'] ?: ($business->user?->email ?? ''),
            'today'          => now()->format('d M Y'),
        ];

        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', function ($m) use ($values) {
            $key = strtolower($m[1]);

            return array_key_exists($key, $values) ? (string) $values[$key] : $m[0];
        }, $text);
    }
}
