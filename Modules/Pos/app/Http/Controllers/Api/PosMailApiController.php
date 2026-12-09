<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Mail\Models\MailFilter;
use Modules\Mail\Models\MailMessage;
use Modules\Mail\Models\MailTemplate;
use Modules\Mail\Models\ScheduledMail;
use Modules\Mail\Services\BusinessMailConfig;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Mail\Services\MailAttachmentService;
use Illuminate\Validation\Rule;
use Modules\Mail\Services\MailboxService;
use Modules\Mail\Services\MailFilterService;
use Modules\Mail\Services\MailTemplateService;
use Modules\Mail\Services\ScheduledMailService;
use Modules\Mail\Support\MailTemplatePresets;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\PosMailComposeService;
use Modules\Pos\Services\PosMailListService;
use Modules\Pos\Services\PosMailRecipientService;

class PosMailApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly BusinessMailerService $mailer,
        private readonly ScheduledMailService $scheduledMails,
        private readonly BusinessMailConfig $config,
        private readonly MailboxService $mailboxes,
        private readonly MailAttachmentService $attachments,
        private readonly MailTemplateService $templateService,
        private readonly MailFilterService $filterService,
        private readonly PosMailComposeService $compose,
        private readonly PosMailRecipientService $recipientBook,
        private readonly PosMailListService $lists,
    ) {}

    /**
     * Grouped thread list (one entry per counterpart address, newest first),
     * paginated: ?page=&per_page=.
     */
    public function threads(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $box    = $request->query('box', 'inbox') === 'sent' ? 'sent' : 'inbox';
        $q      = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['read', 'unread'], true)
            ? $request->query('status') : '';

        return response()->json($this->lists->threads(
            $business, $box, $q, $status,
            (int) $request->query('page', 1),
            PosMailListService::perPage($request->query('per_page')),
        ));
    }

    /**
     * Full conversation timeline for a given counterpart email — both inbound
     * and outbound messages, sorted oldest-first, plus linked customer info.
     * Opens the whole thread as read.
     */
    public function thread(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $contact = trim((string) $request->query('contact', ''));
        $box     = $request->query('box', 'inbox') === 'sent' ? 'sent' : 'inbox';

        if (blank($contact)) {
            return response()->json(['message' => 'Contact email is required.'], 422);
        }

        $contactLower = strtolower($contact);

        if ($box === 'inbox') {
            MailMessage::where('business_id', $business->id)
                ->where('direction', MailMessage::DIRECTION_INBOUND)
                ->where('is_read', false)
                ->whereRaw('LOWER(from_address) = ?', [$contactLower])
                ->update(['is_read' => true]);
        }

        $messages = MailMessage::where('business_id', $business->id)
            ->where(function ($q) use ($contactLower) {
                $q->whereRaw('LOWER(from_address) = ?', [$contactLower])
                  ->orWhereRaw('LOWER(to_address) = ?', [$contactLower]);
            })
            ->orderBy('occurred_at')
            ->limit(50)
            ->get();

        $customer = \Modules\Pos\Models\Customer::where('business_id', $business->id)
            ->whereRaw('LOWER(email) = ?', [$contactLower])
            ->first(['id', 'name', 'email', 'phone']);

        $latestInbound  = $messages->where('direction', MailMessage::DIRECTION_INBOUND)->last();
        $contactName    = $latestInbound?->from_name ?: $contact;
        $lastSubject    = $messages->last()?->subject ?: '(no subject)';
        $replySubject   = str_starts_with($lastSubject, 'Re:') ? $lastSubject : 'Re: ' . $lastSubject;

        return response()->json([
            'data' => [
                'contact_email'  => $contact,
                'contact_name'   => $contactName,
                'reply_subject'  => $replySubject,
                'customer'       => $customer ? [
                    'id'    => $customer->id,
                    'name'  => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                ] : null,
                'messages' => $messages->map(fn (MailMessage $m) => [
                    'id'           => $m->id,
                    'direction'    => $m->direction,
                    'from_name'    => $m->from_name,
                    'from_address' => $m->from_address,
                    'to_address'   => $m->to_address,
                    'subject'      => $m->subject,
                    'body_text'    => $m->body_text,
                    'body_html'    => $m->body_html,
                    'is_read'      => (bool) $m->is_read,
                    'occurred_at'  => $m->occurred_at?->toIso8601String(),
                    'date_label'   => $m->occurred_at?->format('d M, H:i'),
                ]),
            ],
        ]);
    }

    public function messages(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $box    = $request->query('box', 'inbox') === 'sent' ? 'sent' : 'inbox';
        $q      = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['read', 'unread'], true) ? $request->query('status') : '';

        $direction = $box === 'sent'
            ? MailMessage::DIRECTION_OUTBOUND
            : MailMessage::DIRECTION_INBOUND;

        $messages = MailMessage::query()
            ->where('business_id', $business->id)
            ->where('direction', $direction)
            ->when(filled($q), function ($query) use ($q) {
                $query->where(function ($sq) use ($q) {
                    $sq->where('subject', 'like', "%{$q}%")
                       ->orWhere('from_name', 'like', "%{$q}%")
                       ->orWhere('from_address', 'like', "%{$q}%")
                       ->orWhere('to_address', 'like', "%{$q}%");
                });
            })
            ->when($status === 'read',   fn ($q2) => $q2->where('is_read', true))
            ->when($status === 'unread', fn ($q2) => $q2->where('is_read', false))
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $messages->map(fn (MailMessage $m) => $this->formatMessage($m)),
            'meta' => [
                'box'    => $box,
                'unread' => MailMessage::where('business_id', $business->id)
                    ->where('direction', MailMessage::DIRECTION_INBOUND)
                    ->where('is_read', false)
                    ->count(),
            ],
        ]);
    }

    public function show(Request $request, MailMessage $message): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        if ((int) $message->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Message not found.'], 404);
        }

        if ($message->direction === MailMessage::DIRECTION_INBOUND && ! $message->is_read) {
            $message->update(['is_read' => true]);
            $message->refresh();
        }

        return response()->json(['data' => $this->formatMessage($message, true)]);
    }

    public function markRead(Request $request, MailMessage $message): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        if ((int) $message->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Message not found.'], 404);
        }

        $message->update(['is_read' => true]);

        return response()->json(['message' => 'Marked as read.']);
    }

    public function send(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_compose');

        $validated = $request->validate([
            'to'                => ['nullable', 'required_without:recipients', 'email'],
            'recipients'        => ['nullable', 'required_without:to', 'array', 'max:' . PosMailComposeService::MAX_RECIPIENTS],
            'recipients.*'      => ['required', 'email', 'max:190'],
            'subject'           => ['required', 'string', 'max:255'],
            'body'              => ['required', 'string'],
            'scheduled_at'      => ['nullable', 'date', 'after:now'],
            'attachment_base64' => ['nullable', 'string'],
            'attachment_name'   => ['nullable', 'string', 'max:120'],
            'attachments'        => ['nullable', 'array', 'max:' . MailAttachmentService::MAX_FILES],
            'attachments.*.name' => ['required', 'string', 'max:180'],
            'attachments.*.mime' => ['nullable', 'string', 'max:120'],
            'attachments.*.data' => ['required', 'string'],
        ]);

        $recipients = $this->compose->normalizeRecipients($validated['to'] ?? null, $validated['recipients'] ?? []);
        if (count($recipients) > PosMailComposeService::MAX_RECIPIENTS) {
            return response()->json(['message' => 'You can send to at most ' . PosMailComposeService::MAX_RECIPIENTS . ' recipients at a time.'], 422);
        }

        $files  = $this->attachments->decode($validated['attachments'] ?? []);
        $result = $this->compose->deliver(
            $business,
            $recipients,
            $validated['subject'],
            $validated['body'],
            $files,
            $validated['scheduled_at'] ?? null,
            $validated['attachment_base64'] ?? null,
            $validated['attachment_name'] ?? null,
        );

        $sent   = count($result['sent']);
        $failed = $result['failed'];
        $meta   = ['sent_count' => $sent, 'failed' => $failed];

        if ($sent === 0) {
            return response()->json(['message' => $failed[0]['error'] ?? 'Failed to send email. Check your mail settings.'] + $meta, 422);
        }

        $noun    = $sent === 1 ? 'Email' : $sent . ' emails';
        $message = $noun . ($result['scheduled'] ? ' scheduled.' : ' sent.');
        if ($failed) {
            $message .= ' ' . count($failed) . ' could not be sent: ' . implode(', ', array_column($failed, 'email'));
        }

        return response()->json(['message' => $message] + $meta);
    }

    /**
     * Compose preview: the subject/body with {{tokens}} filled for one recipient.
     */
    public function preview(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $validated = $request->validate([
            'to'      => ['nullable', 'email', 'max:190'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body'    => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => $this->compose->preview(
                $business,
                $validated['to'] ?? null,
                (string) ($validated['subject'] ?? ''),
                (string) ($validated['body'] ?? ''),
            ),
        ]);
    }

    /**
     * Compose "To" address book: customers, business users and (only when
     * Human Resources is enabled) HR staff that have an email address.
     */
    public function recipients(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $type = in_array($request->query('type'), PosMailRecipientService::TYPES, true)
            ? $request->query('type') : PosMailRecipientService::TYPE_CUSTOMERS;
        $q    = trim((string) $request->query('q', ''));

        return response()->json([
            'data' => $this->recipientBook->search($business, $type, $q)->values(),
            'meta' => [
                'type'          => $type,
                'staff_enabled' => $this->recipientBook->staffEnabled($business),
            ],
        ]);
    }

    public function templates(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $q = trim((string) $request->query('q', ''));

        $rows = MailTemplate::query()
            ->where('business_id', $business->id)
            ->when(filled($q), fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows->map(fn (MailTemplate $t) => [
                'id'      => $t->id,
                'name'    => $t->name,
                'subject' => $t->subject,
                'body'    => $t->body,
            ]),
        ]);
    }

    public function createTemplate(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        $validated = $request->validate([
            'name'    => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body'    => ['required', 'string'],
        ]);

        $template = MailTemplate::create([
            'business_id' => $business->id,
            'name'        => $validated['name'],
            'subject'     => $validated['subject'] ?? '',
            'body'        => $validated['body'],
        ]);

        return response()->json([
            'data'    => ['id' => $template->id, 'name' => $template->name, 'subject' => $template->subject, 'body' => $template->body],
            'message' => 'Template created.',
        ], 201);
    }

    public function updateTemplate(Request $request, MailTemplate $template): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        if ((int) $template->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Template not found.'], 404);
        }

        $validated = $request->validate([
            'name'    => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body'    => ['required', 'string'],
        ]);

        $template = $this->templateService->update($template, [
            'name'    => $validated['name'],
            'subject' => $validated['subject'] ?? '',
            'body'    => $validated['body'],
        ]);

        return response()->json([
            'data'    => ['id' => $template->id, 'name' => $template->name, 'subject' => $template->subject, 'body' => $template->body],
            'message' => 'Template updated.',
        ]);
    }

    /**
     * Ready-made template library (sales campaigns, reminders, greetings...).
     * Static catalog shared by all businesses; the desktop copies one into the
     * business's own templates when the user customizes it.
     */
    public function templatePresets(Request $request): JsonResponse
    {
        $this->businessOrAbort($request);

        return response()->json([
            'data' => MailTemplatePresets::all(),
            'meta' => [
                'categories' => MailTemplatePresets::categories(),
                'tokens'     => collect(MailTemplatePresets::TOKENS)
                    ->map(fn ($label, $token) => ['token' => $token, 'label' => $label])
                    ->values(),
            ],
        ]);
    }

    public function deleteTemplate(Request $request, MailTemplate $template): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        if ((int) $template->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Template not found.'], 404);
        }

        $template->delete();

        return response()->json(['message' => 'Template deleted.']);
    }

    public function scheduled(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json($this->lists->scheduled(
            $business,
            (int) $request->query('page', 1),
            PosMailListService::perPage($request->query('per_page')),
        ));
    }

    public function cancelScheduled(Request $request, ScheduledMail $scheduledMail): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_compose');

        if ((int) $scheduledMail->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Scheduled mail not found.'], 404);
        }

        $cancelled = $this->scheduledMails->cancel($scheduledMail);

        if (! $cancelled) {
            return response()->json(['message' => 'That email has already been sent and cannot be cancelled.'], 422);
        }

        return response()->json(['message' => 'Scheduled email cancelled.']);
    }

    public function filters(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $rows = $this->filterService->listForBusiness($business);

        $options = fn (array $map) => collect($map)
            ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])
            ->values();

        return response()->json([
            'data' => $rows->map(fn (MailFilter $f) => $this->filterPayload($f)),
            'meta' => [
                'fields'  => $options(MailFilter::fields()),
                'actions' => $options(MailFilter::actions()),
            ],
        ]);
    }

    public function createFilter(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        $filter = $this->filterService->create($business, $this->validatedFilter($request));

        return response()->json([
            'data'    => $this->filterPayload($filter),
            'message' => 'Filter added.',
        ], 201);
    }

    public function updateFilter(Request $request, MailFilter $filter): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        if (! $this->filterService->filterForBusiness($business, $filter)) {
            return response()->json(['message' => 'Filter not found.'], 404);
        }

        $filter = $this->filterService->update($filter, $this->validatedFilter($request));

        return response()->json([
            'data'    => $this->filterPayload($filter),
            'message' => 'Filter updated.',
        ]);
    }

    public function deleteFilter(Request $request, MailFilter $filter): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        if (! $this->filterService->filterForBusiness($business, $filter)) {
            return response()->json(['message' => 'Filter not found.'], 404);
        }

        $this->filterService->delete($filter);

        return response()->json(['message' => 'Filter removed.']);
    }

    public function reorderFilters(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'mail_templates');

        $ids = $request->validate([
            'ids'   => ['required', 'array'],
            'ids.*' => ['integer'],
        ])['ids'];

        $this->filterService->reorder($business, $ids);

        return response()->json(['message' => 'Filter order saved.']);
    }

    private function validatedFilter(Request $request): array
    {
        return $request->validate([
            'field'     => ['required', 'string', Rule::in(array_keys(MailFilter::fields()))],
            'value'     => ['required', 'string', 'max:190'],
            'action'    => ['required', 'string', Rule::in(array_keys(MailFilter::actions()))],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function filterPayload(MailFilter $f): array
    {
        return [
            'id'           => $f->id,
            'field'        => $f->field,
            'field_label'  => $f->fieldLabel(),
            'value'        => $f->value,
            'action'       => $f->action,
            'action_label' => $f->actionLabel(),
            'is_active'    => (bool) $f->is_active,
            'sort_order'   => $f->sort_order,
        ];
    }

    public function testMail(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $validated = $request->validate([
            'to' => ['required', 'email', 'max:190'],
        ]);

        $result = $this->mailer->sendTest($business, $validated['to']);

        if (! $result['success']) {
            return response()->json(['message' => $result['error'] ?? 'Failed to send test email.'], 422);
        }

        return response()->json(['message' => 'Test email sent to ' . $validated['to'] . '.']);
    }

    public function verifyCredentials(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $result   = $this->mailer->verifyCredentials($business);

        return response()->json(['message' => $result['message']], $result['ok'] ? 200 : 422);
    }

    public function syncMailbox(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $result   = $this->mailboxes->syncNow($business);

        if (! $result['success']) {
            return response()->json(['message' => $result['error'] ?? 'Sync failed.'], 422);
        }

        return response()->json(['message' => 'Sync queued — new messages will appear shortly.']);
    }

    public function settingsGet(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $s        = $this->config->get($business);

        return response()->json([
            'data' => [
                'provider'           => $s['provider'],
                'from_address'       => $s['from_address'],
                'from_name'          => $s['from_name'],
                'letterhead_enabled' => $s['letterhead_enabled'],
                'smtp_host'          => $s['smtp_host'],
                'smtp_port'          => $s['smtp_port'],
                'smtp_username'      => $s['smtp_username'],
                'smtp_encryption'    => $s['smtp_encryption'] ?: 'tls',
                'has_smtp_password'  => $this->config->hasSecret($business, 'mail.smtp_password'),
                'has_resend_api_key' => $this->config->hasSecret($business, 'mail.resend_api_key'),
            ],
        ]);
    }

    public function settingsUpdate(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $validated = $request->validate([
            'provider'           => ['sometimes', 'string', 'in:platform,smtp,resend'],
            'from_address'       => ['sometimes', 'nullable', 'email', 'max:190'],
            'from_name'          => ['sometimes', 'nullable', 'string', 'max:150'],
            'letterhead_enabled' => ['sometimes', 'boolean'],
            'smtp_host'          => ['sometimes', 'nullable', 'string', 'max:190'],
            'smtp_port'          => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_username'      => ['sometimes', 'nullable', 'string', 'max:190'],
            'smtp_password'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'smtp_encryption'    => ['sometimes', 'nullable', 'string', 'in:tls,ssl,none'],
            'resend_api_key'     => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $this->config->save($business, $validated);

        return response()->json(['message' => 'Mail settings saved.']);
    }

    private function formatMessage(MailMessage $m, bool $withBody = false): array
    {
        $data = [
            'id'           => $m->id,
            'direction'    => $m->direction,
            'from_address' => $m->from_address,
            'from_name'    => $m->from_name,
            'to_address'   => $m->to_address,
            'subject'      => $m->subject,
            'is_read'      => (bool) $m->is_read,
            'occurred_at'  => $m->occurred_at?->toIso8601String(),
            'date_label'   => $m->occurred_at?->format('d M Y, H:i'),
        ];

        if ($withBody) {
            $data['body_text'] = $m->body_text ?: strip_tags((string) ($m->body_html ?? ''));
        }

        return $data;
    }
}
