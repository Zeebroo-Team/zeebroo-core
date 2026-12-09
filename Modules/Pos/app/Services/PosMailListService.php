<?php

namespace Modules\Pos\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Business\Models\Business;
use Modules\Mail\Models\MailMessage;
use Modules\Mail\Models\ScheduledMail;

/**
 * Paginated lists for the desktop Mail tab (Sent threads, Scheduled queue).
 */
class PosMailListService
{
    public const DEFAULT_PER_PAGE = 20;
    public const MAX_PER_PAGE     = 100;

    public static function perPage(mixed $value): int
    {
        $n = (int) $value;

        return $n > 0 ? min($n, self::MAX_PER_PAGE) : self::DEFAULT_PER_PAGE;
    }

    /**
     * Thread list: one row per counterpart address, newest thread first.
     * Grouping runs in SQL so every thread is counted, not just recent messages.
     */
    public function threads(Business $business, string $box, string $q, string $status, int $page, int $perPage): array
    {
        $direction = $box === 'sent' ? MailMessage::DIRECTION_OUTBOUND : MailMessage::DIRECTION_INBOUND;
        $column    = $box === 'sent' ? 'to_address' : 'from_address';
        $keyExpr   = "LOWER(COALESCE({$column}, ''))";

        $base = $this->messageQuery($business, $direction, $q, $status);

        $groups = (clone $base)->toBase()
            ->selectRaw("{$keyExpr} as contact_key")
            ->selectRaw('COUNT(*) as message_count')
            ->selectRaw('MAX(occurred_at) as latest_at')
            ->selectRaw('SUM(CASE WHEN is_read THEN 0 ELSE 1 END) as unread_count')
            ->groupByRaw($keyExpr)
            ->orderByDesc('latest_at')
            ->paginate($perPage, ['*'], 'page', max(1, $page));

        $keys = collect($groups->items())->pluck('contact_key')->all();

        // Latest message of each thread on this page
        $latest = $keys
            ? (clone $base)
                ->whereRaw("{$keyExpr} IN (" . implode(',', array_fill(0, count($keys), '?')) . ')', $keys)
                ->whereIn('occurred_at', collect($groups->items())->pluck('latest_at')->filter()->all())
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy(fn (MailMessage $m) => strtolower((string) $m->{$column}))
                ->map->first()
            : collect();

        $threads = collect($groups->items())->map(function ($row) use ($box, $latest) {
            $address = (string) $row->contact_key;
            /** @var MailMessage|null $m */
            $m      = $latest->get($address);
            $unread = $box === 'inbox' ? (int) $row->unread_count : 0;

            $name = $box === 'sent'
                ? ($address ?: '(unknown recipient)')
                : (($m?->from_name) ?: ($address ?: '(unknown sender)'));

            return [
                'contact_email'  => $address,
                'contact_name'   => $name,
                'message_count'  => (int) $row->message_count,
                'unread_count'   => $unread,
                'has_unread'     => $unread > 0,
                'latest_subject' => $m?->subject,
                'latest_label'   => $m?->occurred_at?->format('d M, H:i'),
                'latest_ts'      => $m?->occurred_at?->toIso8601String(),
                'preview'        => $m ? mb_substr(strip_tags($m->body_text ?: (string) ($m->body_html ?? '')), 0, 90) : '',
            ];
        })->values();

        $statusCounts = null;
        if ($box === 'inbox') {
            $all    = (clone $base)->count();
            $unread = (clone $base)->where('is_read', false)->count();
            $statusCounts = ['all' => $all, 'unread' => $unread, 'read' => $all - $unread];
        }

        return [
            'data' => $threads,
            'meta' => $this->pageMeta($groups) + [
                'box'           => $box,
                'total_unread'  => MailMessage::where('business_id', $business->id)
                    ->where('direction', MailMessage::DIRECTION_INBOUND)
                    ->where('is_read', false)
                    ->count(),
                'status_counts' => $statusCounts,
            ],
        ];
    }

    /** Pending scheduled emails, soonest first. */
    public function scheduled(Business $business, int $page, int $perPage): array
    {
        $rows = ScheduledMail::query()
            ->where('business_id', $business->id)
            ->where('status', ScheduledMail::STATUS_PENDING)
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', max(1, $page));

        return [
            'data' => collect($rows->items())->map(fn (ScheduledMail $s) => [
                'id'               => $s->id,
                'to_address'       => $s->to_address,
                'subject'          => $s->subject,
                'attachment_count' => count($s->attachments ?? []),
                'scheduled_at'     => $s->scheduled_at?->toIso8601String(),
                'scheduled_label'  => $s->scheduled_at?->format('d M Y, H:i'),
            ])->values(),
            'meta' => $this->pageMeta($rows),
        ];
    }

    private function messageQuery(Business $business, string $direction, string $q, string $status): Builder
    {
        return MailMessage::query()
            ->where('business_id', $business->id)
            ->where('direction', $direction)
            ->when(filled($q), fn ($query) => $query->where(function ($sq) use ($q) {
                $sq->where('subject', 'like', "%{$q}%")
                   ->orWhere('from_name', 'like', "%{$q}%")
                   ->orWhere('from_address', 'like', "%{$q}%")
                   ->orWhere('to_address', 'like', "%{$q}%")
                   ->orWhere('body_text', 'like', "%{$q}%");
            }))
            ->when($status === 'read', fn ($q2) => $q2->where('is_read', true))
            ->when($status === 'unread', fn ($q2) => $q2->where('is_read', false));
    }

    private function pageMeta(LengthAwarePaginator $p): array
    {
        return [
            'current_page' => $p->currentPage(),
            'last_page'    => max(1, $p->lastPage()),
            'per_page'     => $p->perPage(),
            'total'        => $p->total(),
            'from'         => $p->firstItem() ?? 0,
            'to'           => $p->lastItem() ?? 0,
        ];
    }
}
