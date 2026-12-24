<?php

namespace Modules\Developers\Support;

use Illuminate\Validation\ValidationException;

/**
 * Custom headers a business adds to a webhook (for example
 * "Authorization: Bearer ..."). Stored encrypted; values are never sent
 * back in full, and the delivery log keeps them masked.
 */
class WebhookHeaders
{
    public const MAX = 5;

    public const MAX_NAME = 64;

    public const MAX_VALUE = 1000;

    public const MASK = '••••';

    /** Set by us on every request, so they cannot be added or changed. */
    private const RESERVED = ['content-type', 'content-length', 'host', 'user-agent', 'connection', 'transfer-encoding'];

    /**
     * The headers to store from a request. Each row is { name, value } or
     * { name, keep: "<saved name>" } to keep a saved value without typing
     * it again (also when the header is renamed).
     *
     * @param  mixed  $input  the request's "headers" field
     * @param  array<int, array{name: string, value: string}>  $saved
     * @return array<int, array{name: string, value: string}>
     *
     * @throws ValidationException
     */
    public static function resolve(mixed $input, array $saved = []): array
    {
        if ($input === null) {
            return [];
        }
        if (! is_array($input) || ! array_is_list($input)) {
            self::fail('Headers must be a list.');
        }
        if (count($input) > self::MAX) {
            self::fail('Add at most '.self::MAX.' headers.');
        }

        $savedByName = [];
        foreach ($saved as $h) {
            $savedByName[strtolower((string) $h['name'])] = (string) $h['value'];
        }

        $out = [];
        $seen = [];
        foreach ($input as $row) {
            $name = trim((string) (is_array($row) ? ($row['name'] ?? '') : ''));
            if ($name === '') {
                self::fail('Every header needs a name.');
            }
            if (strlen($name) > self::MAX_NAME || ! preg_match('/^[A-Za-z0-9-]+$/', $name)) {
                self::fail("\"{$name}\" is not a valid header name. Use letters, numbers and - only.");
            }
            $lower = strtolower($name);
            if (in_array($lower, self::RESERVED, true) || str_starts_with($lower, 'x-zeebroo-')) {
                self::fail("{$name}: this header is set by Zeebroo and can't be changed.");
            }
            if (isset($seen[$lower])) {
                self::fail("{$name} is added twice.");
            }
            $seen[$lower] = true;

            if (array_key_exists('value', $row) && $row['value'] !== null) {
                $value = (string) $row['value'];
            } else {
                $keep = strtolower(trim((string) ($row['keep'] ?? $name)));
                if (! array_key_exists($keep, $savedByName)) {
                    self::fail("Enter a value for {$name}.");
                }
                $value = $savedByName[$keep];
            }

            $value = trim($value);
            if ($value === '') {
                self::fail("Enter a value for {$name}.");
            }
            if (strlen($value) > self::MAX_VALUE) {
                self::fail("The value of {$name} is too long (".self::MAX_VALUE.' characters at most).');
            }
            if (preg_match('/[\r\n\0]/', $value)) {
                self::fail("The value of {$name} can't have line breaks.");
            }

            $out[] = ['name' => $name, 'value' => $value];
        }

        return $out;
    }

    /** "••••a1b2": only the last 4 characters, and none of a short value. */
    public static function mask(string $value): string
    {
        return self::MASK.(mb_strlen($value) > 8 ? mb_substr($value, -4) : '');
    }

    /** What the API shows: names and masked values. */
    public static function hints(?array $headers): array
    {
        return array_map(fn ($h) => ['name' => $h['name'], 'hint' => self::mask((string) $h['value'])], $headers ?? []);
    }

    /** name => real value, for sending. */
    public static function toSend(?array $headers): array
    {
        $out = [];
        foreach ($headers ?? [] as $h) {
            $out[$h['name']] = (string) $h['value'];
        }

        return $out;
    }

    /** name => masked value, for the delivery log. */
    public static function toLog(?array $headers): array
    {
        return array_map(fn ($v) => self::mask($v), self::toSend($headers));
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['headers' => $message]);
    }
}
