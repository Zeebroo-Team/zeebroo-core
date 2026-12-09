<?php

namespace Modules\Mail\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Decodes base64 attachments sent by API clients (desktop compose) and
 * stores/removes them for scheduled mails, which are sent later by a job.
 */
class MailAttachmentService
{
    public const MAX_FILES       = 10;
    public const MAX_TOTAL_BYTES = 15 * 1024 * 1024;
    public const DISK            = 'local';

    /**
     * @param  array<int, array{name: string, mime?: ?string, data: string}>  $items
     * @return array<int, array{name: string, mime: ?string, data: string}>  raw bytes in `data`
     */
    public function decode(array $items): array
    {
        if (count($items) > self::MAX_FILES) {
            throw ValidationException::withMessages([
                'attachments' => 'You can attach up to ' . self::MAX_FILES . ' files.',
            ]);
        }

        $files = [];
        $total = 0;

        foreach ($items as $i => $item) {
            $data = base64_decode((string) ($item['data'] ?? ''), true);

            if ($data === false || $data === '') {
                throw ValidationException::withMessages([
                    "attachments.{$i}.data" => 'Attachment "' . ($item['name'] ?? '') . '" could not be read.',
                ]);
            }

            $total += strlen($data);

            if ($total > self::MAX_TOTAL_BYTES) {
                throw ValidationException::withMessages([
                    'attachments' => 'Attachments are too large. The total limit is ' . (self::MAX_TOTAL_BYTES / 1024 / 1024) . ' MB.',
                ]);
            }

            $files[] = [
                'name' => $this->safeName((string) ($item['name'] ?? 'attachment')),
                'mime' => filled($item['mime'] ?? null) ? (string) $item['mime'] : null,
                'data' => $data,
            ];
        }

        return $files;
    }

    /**
     * Writes decoded files to private storage and returns their metadata
     * (no bytes) for saving on the scheduled mail row.
     *
     * @param  array<int, array{name: string, mime: ?string, data: string}>  $files
     * @return array<int, array{name: string, mime: ?string, disk: string, path: string, size: int}>
     */
    public function store(int $businessId, array $files): array
    {
        $dir    = 'mail-scheduled/' . $businessId . '/' . Str::uuid();
        $stored = [];

        foreach ($files as $i => $file) {
            $path = $dir . '/' . $i . '-' . $file['name'];
            Storage::disk(self::DISK)->put($path, $file['data']);

            $stored[] = [
                'name' => $file['name'],
                'mime' => $file['mime'],
                'disk' => self::DISK,
                'path' => $path,
                'size' => strlen($file['data']),
            ];
        }

        return $stored;
    }

    /**
     * @param  array<int, array{disk?: string, path?: string}>|null  $stored
     */
    public function delete(?array $stored): void
    {
        foreach ($stored ?? [] as $file) {
            if (filled($file['path'] ?? null)) {
                Storage::disk($file['disk'] ?? self::DISK)->delete($file['path']);
            }
        }
    }

    private function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>:|?*\/\\\\]/u', '_', $name) ?? 'attachment';
        $name = trim($name, ". \t");

        return $name === '' ? 'attachment' : mb_substr($name, 0, 150);
    }
}
