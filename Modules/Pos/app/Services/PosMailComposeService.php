<?php

namespace Modules\Pos\Services;

use Modules\Business\Models\Business;
use Modules\Mail\Mail\ComposedMail;
use Modules\Mail\Models\MailMessage;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Mail\Services\ScheduledMailService;

/**
 * Sends (or schedules) a composed mail to one or more recipients. Each
 * recipient gets an individual copy, so addresses are never exposed to the
 * other recipients and {{tokens}} are filled per person.
 */
class PosMailComposeService
{
    /** Upper bound per compose, keeps a synchronous send within request time. */
    public const MAX_RECIPIENTS = 100;

    public function __construct(
        private readonly BusinessMailerService $mailer,
        private readonly ScheduledMailService $scheduledMails,
        private readonly PosMailPlaceholderRenderer $placeholders,
        private readonly PosMailRecipientService $recipients,
    ) {}

    /**
     * How a composed mail will read for one recipient, with {{tokens}} filled.
     * Without an email the generic fallbacks ("there", "Valued Customer") show.
     *
     * @return array{to: ?string, name: ?string, known: bool, subject: string, body: string}
     */
    public function preview(Business $business, ?string $to, string $subject, string $body): array
    {
        $to   = filled($to) ? trim($to) : null;
        $name = $to !== null ? $this->recipients->nameForEmail($business, $to) : null;

        return [
            'to'      => $to,
            'name'    => $name,
            'known'   => $name !== null,
            'subject' => $this->placeholders->render($business, $subject, $to),
            'body'    => $this->placeholders->render($business, $body, $to),
        ];
    }

    /**
     * Lower-cased, de-duplicated list of addresses from `to` and `recipients`.
     *
     * @param  list<string>  $recipients
     * @return list<string>
     */
    public function normalizeRecipients(?string $to, array $recipients): array
    {
        $all = array_merge(filled($to) ? [$to] : [], $recipients);
        $out = [];
        foreach ($all as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '') {
                $out[$email] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * @param  list<string>  $recipients
     * @param  list<array{name: string, mime: ?string, data: string}>  $files
     * @return array{sent: list<string>, failed: list<array{email: string, error: string}>, scheduled: bool}
     */
    public function deliver(
        Business $business,
        array $recipients,
        string $subject,
        string $body,
        array $files = [],
        ?string $scheduledAt = null,
        ?string $legacyAttachment = null,
        ?string $legacyAttachmentName = null,
    ): array {
        $sent   = [];
        $failed = [];

        foreach ($recipients as $to) {
            $subj = $this->placeholders->render($business, $subject, $to);
            $text = $this->placeholders->render($business, $body, $to);

            if (filled($scheduledAt)) {
                $this->scheduledMails->schedule($business, [
                    'to'           => $to,
                    'subject'      => $subj,
                    'body'         => $text,
                    'scheduled_at' => $scheduledAt,
                    'files'        => $files,
                ]);
                $sent[] = $to;

                continue;
            }

            $bodyHtml = nl2br(htmlspecialchars($text));
            $result   = $this->mailer->send(
                $business,
                new ComposedMail($subj, $bodyHtml, $legacyAttachment, $legacyAttachmentName, $files),
                $to,
            );

            if (! $result['success']) {
                $failed[] = ['email' => $to, 'error' => $result['error'] ?? 'Failed to send email. Check your mail settings.'];

                continue;
            }

            MailMessage::create([
                'business_id'  => $business->id,
                'direction'    => MailMessage::DIRECTION_OUTBOUND,
                'from_address' => $business->user?->email,
                'to_address'   => $to,
                'subject'      => $subj,
                'body_text'    => $text,
                'body_html'    => $bodyHtml,
                'is_read'      => true,
                'occurred_at'  => now(),
            ]);
            $sent[] = $to;
        }

        return ['sent' => $sent, 'failed' => $failed, 'scheduled' => filled($scheduledAt)];
    }
}
