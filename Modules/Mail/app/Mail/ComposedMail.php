<?php

namespace Modules\Mail\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ComposedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{name: string, mime?: ?string, data?: string, disk?: string, path?: string}>  $files
     *         Each file carries either raw bytes in `data`, or a `disk` + `path` pointing at a stored file.
     */
    public function __construct(
        public string  $emailSubject,
        public string  $bodyHtml,
        public ?string $attachmentBase64 = null,
        public ?string $attachmentName   = null,
        public array   $files            = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->emailSubject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail::emails.composed',
            with: ['bodyHtml' => $this->bodyHtml],
        );
    }

    public function attachments(): array
    {
        $out = [];

        // Legacy single-PDF attachment (Design module "send as PDF").
        if (filled($this->attachmentBase64)) {
            $name = filled($this->attachmentName) ? $this->attachmentName : 'design.pdf';
            $data = base64_decode($this->attachmentBase64, strict: true);

            if ($data !== false) {
                $out[] = Attachment::fromData(fn () => $data, $name)->withMime('application/pdf');
            }
        }

        foreach ($this->files as $file) {
            $name = $file['name'] ?? 'attachment';
            $mime = $file['mime'] ?? null;

            if (isset($file['data'])) {
                $data       = $file['data'];
                $attachment = Attachment::fromData(fn () => $data, $name);
            } elseif (isset($file['path'])) {
                $attachment = Attachment::fromStorageDisk($file['disk'] ?? 'local', $file['path'])->as($name);
            } else {
                continue;
            }

            $out[] = filled($mime) ? $attachment->withMime($mime) : $attachment;
        }

        return $out;
    }
}
