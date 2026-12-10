<?php

namespace Modules\Ecommerce\Support;

/**
 * Rich text for store pages (shipping, returns, privacy, terms).
 *
 * The desktop editor sends basic HTML (bold, italic, headings, lists, links...).
 * Older values and plain API clients send plain text. Both are accepted: HTML is
 * cleaned with HTMLPurifier on save and again on output, plain text is escaped
 * and turned into paragraphs when shown.
 */
class RichText
{
    public const ALLOWED = 'p,br,b,strong,i,em,u,s,strike,h2,h3,h4,ul,ol,li,blockquote,hr,a[href]';

    /** True when the value holds formatting tags (not just text). */
    public static function isHtml(?string $value): bool
    {
        return (bool) preg_match('#</?(p|br|b|strong|i|em|u|s|strike|h[1-6]|ul|ol|li|blockquote|hr|a|div|span)\b[^>]*>#i', (string) $value);
    }

    /** Value to store: cleaned HTML, or trimmed plain text. Null when it has no text. */
    public static function forStorage(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (self::isHtml($value)) {
            $value = trim(self::purifier()->purify($value));
        }

        return self::plainText($value) === '' ? null : $value;
    }

    /** Safe HTML for the storefront, from either stored HTML or plain text. */
    public static function toHtml(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (self::isHtml($value)) {
            return trim(self::purifier()->purify($value));
        }

        return collect(preg_split('/\n\s*\n/', str_replace("\r", '', $value)))
            ->map(fn ($p) => trim($p))
            ->filter(fn ($p) => $p !== '')
            ->map(fn ($p) => '<p>' . nl2br(e($p), false) . '</p>')
            ->implode('');
    }

    /** Readable text of a value (length and empty checks). */
    public static function plainText(?string $value): string
    {
        $text = preg_replace('#<(br|hr|/p|/li|/h[1-6]|/blockquote)\b[^>]*>#i', ' ', (string) $value);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private static function purifier(): \HTMLPurifier
    {
        static $purifier = null;

        if ($purifier === null) {
            $config = \HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', self::ALLOWED);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.TargetBlank', true);
            $config->set('HTML.Nofollow', true);
            $config->set('AutoFormat.RemoveEmpty', true);
            $purifier = new \HTMLPurifier($config);
        }

        return $purifier;
    }
}
