<?php

namespace Modules\Mail\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Mail\Models\ScheduledMail;

class ScheduledMailService
{
    public function __construct(private readonly MailAttachmentService $attachments) {}

    public function listForBusiness(Business $business): Collection
    {
        return ScheduledMail::where('business_id', $business->id)
            ->orderByDesc('scheduled_at')
            ->get();
    }

    /**
     * @param  array{to: string, subject: string, body: string, scheduled_at: mixed, files?: array}  $data
     *         `files` are decoded attachments from MailAttachmentService::decode().
     */
    public function schedule(Business $business, array $data): ScheduledMail
    {
        $stored = ! empty($data['files'])
            ? $this->attachments->store($business->id, $data['files'])
            : null;

        return ScheduledMail::create([
            'business_id'  => $business->id,
            'to_address'   => $data['to'],
            'subject'      => $data['subject'],
            'body'         => $data['body'],
            'attachments'  => $stored,
            // Clients send an ISO timestamp with an offset; store it in the app timezone
            // so a +05:30 time is not saved as if it were UTC wall-clock time.
            'scheduled_at' => Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone')),
            'status'       => ScheduledMail::STATUS_PENDING,
        ]);
    }

    public function cancel(ScheduledMail $scheduled): bool
    {
        if ($scheduled->status !== ScheduledMail::STATUS_PENDING) {
            return false;
        }

        $scheduled->update(['status' => ScheduledMail::STATUS_CANCELLED]);
        $this->attachments->delete($scheduled->attachments);

        return true;
    }

    public function scheduledForBusiness(Business $business, ScheduledMail $scheduled): ?ScheduledMail
    {
        return $scheduled->business_id === $business->id ? $scheduled : null;
    }

    /**
     * Scheduled mails that are due, excluding businesses that have since
     * disabled the Mail feature — they stay pending and get picked up again
     * once the feature is re-enabled, rather than being sent or dropped.
     *
     * @return Collection<int, ScheduledMail>
     */
    public function due(): Collection
    {
        return ScheduledMail::where('status', ScheduledMail::STATUS_PENDING)
            ->where('scheduled_at', '<=', now())
            ->with('business')
            ->get()
            ->filter(fn (ScheduledMail $scheduled) => $scheduled->business?->hasFeature('mail') ?? true)
            ->values();
    }
}
