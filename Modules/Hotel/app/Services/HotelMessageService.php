<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\CRM\Services\CrmSettingsService;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelMessage;
use Modules\Hotel\Support\HotelMessageTexts;
use Modules\Mail\Mail\ComposedMail;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Pos\Services\PosSettingsService;

/** Messages to guests about their booking: the texts, sending by email, and what was sent. */
class HotelMessageService
{
    /** The kind of a text that staff wrote themselves, for guests in the hotel. */
    public const NOTICE = 'notice';

    /** Filled in for each guest. The desktop has the same list in hotel-guest-mail.js. */
    private const NOTICE_WORDS = ['name', 'room'];

    private const KEY = 'hotel.messages';

    public function __construct(
        private readonly BusinessMailerService $mailer,
        private readonly HotelBillPdfService $pdf,
        private readonly CrmSettingsService $phones,
    ) {}

    // ── Settings ────────────────────────────────────────────────────────────

    /** @return array{check_in_time: ?string, check_out_time: ?string, rules: ?string} */
    public function house(Business $business): array
    {
        $saved = $this->saved($business);

        return ['check_in_time' => $saved['check_in_time'] ?? null, 'check_out_time' => $saved['check_out_time'] ?? null, 'rules' => $saved['rules'] ?? null];
    }

    /** @return array<string, array{subject: string, text: string}> */
    public function texts(Business $business): array
    {
        $saved = $this->saved($business)['texts'] ?? [];

        return array_map(fn (string $kind) => ($saved[$kind] ?? []) + HotelMessageTexts::first($kind), array_combine($kinds = array_keys(HotelMessageTexts::NAMES), $kinds));
    }

    /** @param array<string, mixed> $data house details and texts; a text that is the same as the first one is not saved */
    public function save(Business $business, array $data): void
    {
        $texts = [];
        foreach (HotelMessageTexts::NAMES as $kind => $name) {
            $text = ['subject' => $data['texts'][$kind]['subject'], 'text' => preg_replace('/\r\n?/', "\n", $data['texts'][$kind]['text'])];
            if ($wrong = HotelMessageTexts::unknown($text['subject'].' '.$text['text'])) {
                throw ValidationException::withMessages(["texts.$kind" => "$name: {{$wrong[0]}} is not a word that can be filled in. Use the words from the list."]);
            }
            if ($text !== HotelMessageTexts::first($kind)) {
                $texts[$kind] = $text;
            }
        }
        $business->setSetting(self::KEY, ['check_in_time' => $data['check_in_time'] ?? null, 'check_out_time' => $data['check_out_time'] ?? null,
            'rules' => $data['rules'] ?? null, 'texts' => $texts]);
    }

    // ── One booking ─────────────────────────────────────────────────────────

    /** The messages for this booking, filled in. @return list<array{kind: string, name: string, subject: string, text: string, has_bill: bool}> */
    public function messages(Business $business, HotelBooking $booking): array
    {
        $texts = $this->texts($business);
        $values = $this->values($business, $booking);

        return array_map(fn (string $kind) => [
            'kind'     => $kind,
            'name'     => HotelMessageTexts::NAMES[$kind],
            'subject'  => preg_replace('/\s+/', ' ', HotelMessageTexts::fill($texts[$kind]['subject'], $values)),
            'text'     => HotelMessageTexts::fill($texts[$kind]['text'], $values),
            'has_bill' => $kind === 'bill', // the PDF goes with the email
        ], HotelMessageTexts::FOR_STATUS[$booking->status] ?? []);
    }

    /** The number for a wa.me link: digits with the country code. */
    public function whatsappNumber(Business $business, ?string $phone): ?string
    {
        return $this->phones->normalizePhone($business, $phone);
    }

    /**
     * Send an email, or write down that WhatsApp was opened with the text.
     *
     * @param array{kind: string, channel: string, to: string, subject?: ?string, text: string} $data
     */
    public function send(Business $business, HotelBooking $booking, array $data, ?string $by): HotelMessage
    {
        if (! in_array($data['kind'], HotelMessageTexts::FOR_STATUS[$booking->status] ?? [], true)) {
            throw ValidationException::withMessages(['kind' => 'The booking was changed meanwhile, so this message does not fit any more. Open the booking again.']);
        }
        $email = $data['channel'] === 'email';
        if (! $email && ! $this->whatsappNumber($business, $data['to'])) {
            throw ValidationException::withMessages(['to' => 'Check the phone number.']);
        }

        $error = null;
        if ($email) {
            $files = $data['kind'] === 'bill'
                ? [['name' => 'Bill '.HotelBooking::reference($booking->number).'.pdf', 'mime' => 'application/pdf', 'data' => $this->pdf->make($business, $booking)]] : [];
            $error = $this->email($business, $data, $files);
        }

        return $this->writeDown($business, $booking, $data, $error, $by);
    }

    /**
     * An own text to a guest who is in the hotel, by email.
     *
     * @param array{to: string, subject: string, text: string} $data
     */
    public function notice(Business $business, HotelBooking $booking, array $data, ?string $by): HotelMessage
    {
        if ($booking->status !== 'checked_in') {
            throw ValidationException::withMessages(['to' => 'This guest is not in the hotel any more.']);
        }
        preg_match_all('/\{([a-z_]+)\}/i', $data['subject'].' '.$data['text'], $m);
        if ($wrong = array_diff($m[1], self::NOTICE_WORDS)) {
            throw ValidationException::withMessages(['text' => '{'.reset($wrong).'} is not a word that can be filled in. Use {name} or {room}.']);
        }
        $words = [
            '{name}' => (string) ($booking->customer?->name ?? $booking->guest_name),
            '{room}' => $booking->stays->whereNull('left_on')->pluck('room_name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->join(', '),
        ];
        $data = [
            'kind'    => self::NOTICE,
            'channel' => 'email',
            'to'      => $data['to'],
            'subject' => mb_substr(preg_replace('/\s+/', ' ', strtr($data['subject'], $words)), 0, 200),
            'text'    => strtr($data['text'], $words),
        ];

        return $this->writeDown($business, $booking, $data, $this->email($business, $data), $by);
    }

    /** @param list<array<string, string>> $files @return ?string why it was not sent */
    private function email(Business $business, array $data, array $files = []): ?string
    {
        $result = $this->mailer->send($business, new ComposedMail($data['subject'], nl2br(e($data['text'])), files: $files), $data['to']);

        return $result['success'] ? null : ($result['error'] ?: 'The email could not be sent.');
    }

    private function writeDown(Business $business, HotelBooking $booking, array $data, ?string $error, ?string $by): HotelMessage
    {
        $email = $data['channel'] === 'email';
        if (! $error) {
            $this->keepContact($booking, $email ? 'email' : 'phone', $data['to']);
        }

        return HotelMessage::create([
            'business_id' => $business->id, 'booking_id' => $booking->id, 'kind' => $data['kind'], 'channel' => $data['channel'], 'recipient' => $data['to'],
            'subject' => $email ? $data['subject'] : null, 'body' => $data['text'], 'status' => $error ? 'failed' : ($email ? 'sent' : 'opened'),
            'error' => $error ? mb_substr($error, 0, 500) : null, 'sent_by' => $by,
        ]);
    }

    // ── Shared ──────────────────────────────────────────────────────────────

    /** @return array<string, string> the words of HotelMessageTexts::WORDS; empty when there is nothing to say */
    private function values(Business $business, HotelBooking $b): array
    {
        $house = $this->house($business);
        $money = fn (float $v) => $v > 0 ? $this->pdf->money($business, $v) : '';
        $date = fn ($d) => $d->format('l, j F Y');
        $time = fn (?string $t) => $t ? CarbonImmutable::parse($t)->format('g:i A') : '';
        $paid = $b->paid();
        $closed = in_array($b->status, ['cancelled', 'no_show'], true);

        return [
            'guest'          => (string) ($b->customer?->name ?? $b->guest_name),
            'hotel'          => (string) $business->name,
            'address'        => trim((string) $business->getSetting(PosSettingsService::KEY_RECEIPT_ADDRESS, '')),
            'booking'        => HotelBooking::reference($b->number),
            'arrival'        => $date($b->check_in),
            'departure'      => $date($b->check_out),
            'nights'         => (string) (int) $b->check_in->diffInDays($b->check_out),
            'guests'         => (string) $b->lines->sum('guests'),
            'rooms'          => $b->lines->map(fn (HotelBookingLine $l) => "$l->rooms x $l->type_name")->join(', '),
            'package'        => (string) $b->package_name,
            'total'          => $money(round($b->guestPart() + $b->websitePart(), 2)), // what a company pays is not the guest's business
            'paid'           => $money(round($paid + $b->websitePart(), 2)),
            'balance'        => $closed ? '' : $money(round($b->guestPart() - $paid, 2)),
            'given_back'     => $closed ? $money(-1 * (float) $b->payments->where('amount', '<', 0)->sum('amount')) : '',
            'kept'           => $closed ? $money(round($paid + $b->websitePart(), 2)) : '',
            'check_in_time'  => $time($house['check_in_time']),
            'check_out_time' => $time($house['check_out_time']),
            'rules'          => (string) $house['rules'],
        ];
    }

    /** An address typed here is saved on the guest when the guest had none. */
    private function keepContact(HotelBooking $booking, string $field, string $value): void
    {
        if ($booking->customer && blank($booking->customer->{$field})) {
            $booking->customer->update([$field => $value]);
        }
    }

    /** @return array<string, mixed> */
    private function saved(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);

        return is_array($saved) ? $saved : [];
    }
}
