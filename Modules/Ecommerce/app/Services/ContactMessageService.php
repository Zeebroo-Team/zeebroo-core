<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Models\ContactMessage;
use Modules\Ecommerce\Models\Store;

/**
 * Messages from the website's contact form (Website Design → Contact page): checked against
 * the store's own form fields, saved, and listed in the desktop E-Commerce → Messages inbox.
 */
class ContactMessageService
{
    /**
     * Save a message sent from the contact form. $given = answers keyed by field key.
     * Throws a ValidationException (errors keyed "fields.{key}") when an answer is missing or wrong.
     */
    public function submit(Store $store, array $given, ?string $branch = null, ?string $ip = null): ContactMessage
    {
        $page = $store->resolvedContactPage();
        if (! $page['form_on']) {
            throw ValidationException::withMessages(['form' => 'This store is not taking messages here. Please contact them by phone or email.']);
        }

        $answers = $this->answers($page['fields'], $given);

        // Branch picked on the form: only one of the store's branches counts.
        $names  = array_values(array_filter(array_column($page['branches'], 'name')));
        $branch = is_string($branch) && in_array(trim($branch), $names, true) ? trim($branch) : null;

        // The main details (shown in the inbox list) come from the fields that hold them.
        $pick = function (callable $match) use ($page, $answers) {
            foreach ($page['fields'] as $f) {
                if ($match($f) && isset($answers[$f['key']])) {
                    return $answers[$f['key']]['value'];
                }
            }

            return null;
        };
        $name    = $pick(fn ($f) => $f['key'] === 'name') ?? $pick(fn ($f) => $f['type'] === 'text' && preg_match('/name/i', $f['label']));
        $email   = $pick(fn ($f) => $f['type'] === 'email');
        $phone   = $pick(fn ($f) => $f['type'] === 'phone');
        $subject = $pick(fn ($f) => $f['key'] === 'subject');
        $message = $pick(fn ($f) => $f['key'] === 'message') ?? $pick(fn ($f) => $f['type'] === 'textarea');

        $contact = ContactMessage::create([
            'business_id' => $store->business_id,
            'store_id'    => $store->id,
            'name'        => $name !== null ? mb_substr($name, 0, 150) : null,
            'email'       => $email !== null ? mb_substr($email, 0, 150) : null,
            'phone'       => $phone !== null ? mb_substr($phone, 0, 40) : null,
            'subject'     => $subject !== null ? mb_substr($subject, 0, 200) : null,
            'message'     => $message,
            'fields'      => array_values($answers),
            'branch'      => $branch,
            'ip'          => $ip,
        ]);

        \Modules\Developers\Support\BusinessEvent::fireFor('ecom.message.received', (int) $store->business_id, [
            'message' => [
                'id'       => $contact->id,
                'store_id' => $store->id,
                'name'     => $contact->name,
                'email'    => $contact->email,
                'phone'    => $contact->phone,
                'subject'  => $contact->subject,
                'message'  => $contact->message,
                'fields'   => $contact->fields,
                'branch'   => $contact->branch,
            ],
        ]);

        return $contact;
    }

    /**
     * Check the answers against the form's fields. Returns key => {key, label, value} for every
     * answered field (tick boxes as Yes / No).
     */
    public function answers(array $fields, array $given): array
    {
        $out    = [];
        $errors = [];
        foreach ($fields as $f) {
            $raw   = $given[$f['key']] ?? null;
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            $err   = "fields.{$f['key']}";

            if ($f['type'] === 'checkbox') {
                $ticked = $value !== '' && filter_var($value, FILTER_VALIDATE_BOOLEAN);
                if ($f['required'] && ! $ticked) {
                    $errors[$err] = "Please tick \"{$f['label']}\".";
                    continue;
                }
                $out[$f['key']] = ['key' => $f['key'], 'label' => $f['label'], 'value' => $ticked ? 'Yes' : 'No'];
                continue;
            }

            if ($value === '') {
                if ($f['required']) {
                    $errors[$err] = $f['type'] === 'select' ? "Choose {$f['label']}." : "Enter {$f['label']}.";
                }
                continue;
            }

            $max = $f['type'] === 'textarea' ? 5000 : 255;
            if (mb_strlen($value) > $max) {
                $errors[$err] = "{$f['label']} can be at most {$max} characters.";
            } elseif ($f['type'] === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$err] = "Enter a valid email address for {$f['label']}.";
            } elseif ($f['type'] === 'phone' && ! preg_match('/^\+?[0-9 ()-]{7,20}$/', $value)) {
                $errors[$err] = "Enter a valid phone number for {$f['label']}.";
            } elseif ($f['type'] === 'number' && ! is_numeric($value)) {
                $errors[$err] = "{$f['label']} must be a number.";
            } elseif ($f['type'] === 'date' && ! (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
                $errors[$err] = "{$f['label']} must be a valid date.";
            } elseif ($f['type'] === 'select' && ! in_array($value, $f['options'], true)) {
                $errors[$err] = "Choose one of the listed options for {$f['label']}.";
            } else {
                $out[$f['key']] = ['key' => $f['key'], 'label' => $f['label'], 'value' => $value];
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** Inbox list, newest first. status = unread | read | '' (all). */
    public function list(Business $business, string $status = '', string $search = '', int $perPage = 30): LengthAwarePaginator
    {
        return ContactMessage::where('business_id', $business->id)
            ->when($status === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($status === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('message', 'like', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(Business $business, int $id): ContactMessage
    {
        return ContactMessage::where('business_id', $business->id)->findOrFail($id);
    }

    public function unreadCount(Business $business): int
    {
        return ContactMessage::where('business_id', $business->id)->whereNull('read_at')->count();
    }

    public function setRead(ContactMessage $msg, bool $read): ContactMessage
    {
        $msg->read_at = $read ? ($msg->read_at ?? now()) : null;
        $msg->save();

        return $msg;
    }

    public function readAll(Business $business): int
    {
        return ContactMessage::where('business_id', $business->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function latest(Business $business, int $limit = 5)
    {
        return ContactMessage::where('business_id', $business->id)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
    }

    public function format(ContactMessage $m): array
    {
        return [
            'id'         => $m->id,
            'name'       => $m->name,
            'email'      => $m->email,
            'phone'      => $m->phone,
            'subject'    => $m->subject,
            'message'    => $m->message,
            'branch'     => $m->branch,
            'fields'     => $m->fields ?? [],
            'is_read'    => $m->read_at !== null,
            'read_at'    => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
