<?php

namespace Modules\Business\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\BusinessPageComplaint;
use Modules\Business\Models\BusinessPageComplaintMessage;
use Modules\Business\Models\BusinessPublicPage;
use Modules\CRM\Services\DuplicateLeadService;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\Sale;
use Modules\Product\Models\Product;
use Modules\Product\Services\ProductLoyaltyPricingService;

/**
 * Customer accounts on the public business page (/{slug}): sign up and sign in
 * with name, phone and password, profile and password changes, member
 * (loyalty) prices and complaints. Accounts are the business's own POS
 * customers (pos_customers), so a sign-up from the page shows up in the POS and
 * CRM, and an existing POS customer can claim their record by phone.
 *
 * The signed-in customer is kept in the web session per business, so one
 * browser can be signed in to several shops' pages at once.
 */
class BusinessPageCustomerService
{
    public const PASSWORD_MIN = 6;

    public const LOYALTY_LIMIT = 24;

    public function __construct(
        private readonly DuplicateLeadService $duplicates,
        private readonly ProductLoyaltyPricingService $loyaltyPricing,
    ) {}

    private function sessionKey(BusinessPublicPage $page): string
    {
        return 'bpp_customer.' . $page->business_id;
    }

    // ── Session ──────────────────────────────────────────────────────────────

    /** The customer signed in on this page, or null. A deleted customer signs out. */
    public function current(Request $request, BusinessPublicPage $page): ?Customer
    {
        if (! $page->customer_accounts) {
            return null;
        }

        $id = $request->session()->get($this->sessionKey($page));
        if (! $id) {
            return null;
        }

        $customer = Customer::where('business_id', $page->business_id)->whereKey($id)->first();
        if (! $customer || ! $customer->password) {
            $request->session()->forget($this->sessionKey($page));

            return null;
        }

        return $customer;
    }

    public function signIn(Request $request, BusinessPublicPage $page, Customer $customer): void
    {
        $request->session()->regenerate();
        $request->session()->put($this->sessionKey($page), $customer->id);
    }

    public function signOut(Request $request, BusinessPublicPage $page): void
    {
        $request->session()->forget($this->sessionKey($page));
        $request->session()->regenerateToken();
    }

    // ── Sign up / sign in ────────────────────────────────────────────────────

    /** Customers of the business with this phone number (any format), account holders first. */
    private function byPhone(BusinessPublicPage $page, string $phone): Collection
    {
        return $this->duplicates->matchingCustomers($page->business_id, $phone, null)
            ->sortByDesc(fn (Customer $c) => $c->password ? 1 : 0)
            ->values();
    }

    /**
     * A new account. A POS customer with the same phone and no password yet is
     * claimed (keeps their sales and loyalty history); one that already has a
     * password must sign in instead.
     *
     * @throws ValidationException
     */
    public function register(BusinessPublicPage $page, string $name, string $phone, string $password): Customer
    {
        $existing = $this->byPhone($page, $phone);

        if ($existing->contains(fn (Customer $c) => $c->password)) {
            throw ValidationException::withMessages([
                'phone' => ['This phone number already has an account. Please sign in.'],
            ]);
        }

        $customer = $existing->first();
        if ($customer) {
            $customer->forceFill(['password' => $password])->save();

            return $customer;
        }

        return Customer::create([
            'business_id'   => $page->business_id,
            'name'          => Str::limit(trim($name), 120, ''),
            'phone'         => trim($phone),
            'customer_type' => 'retail',
            'password'      => $password,
        ]);
    }

    /** The account for this phone and password, or null. */
    public function attempt(BusinessPublicPage $page, string $phone, string $password): ?Customer
    {
        foreach ($this->byPhone($page, $phone) as $customer) {
            if ($customer->password && Hash::check($password, $customer->password)) {
                return $customer;
            }
        }

        return null;
    }

    // ── Profile ──────────────────────────────────────────────────────────────

    /** @throws ValidationException */
    public function updateProfile(BusinessPublicPage $page, Customer $customer, string $name, string $phone): Customer
    {
        $phone = trim($phone);
        if ($phone !== (string) $customer->phone) {
            $taken = $this->duplicates->matchingCustomers($page->business_id, $phone, null, $customer->id)
                ->contains(fn (Customer $c) => $c->password);
            if ($taken) {
                throw ValidationException::withMessages([
                    'phone' => ['Another account already uses this phone number.'],
                ]);
            }
        }

        $customer->fill(['name' => Str::limit(trim($name), 120, ''), 'phone' => $phone])->save();

        return $customer;
    }

    /** @throws ValidationException */
    public function changePassword(Customer $customer, string $current, string $new): void
    {
        if (! Hash::check($current, (string) $customer->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password is not correct.'],
            ]);
        }

        $customer->forceFill(['password' => $new])->save();
    }

    // ── Member (loyalty) prices ──────────────────────────────────────────────

    /**
     * Loyalty-redeemable products with the price this customer pays, in the
     * shape of the page's product rows (see BusinessPublicPageService::fmtProduct).
     * Products marked "not for sale" to loyalty customers are left out.
     *
     * A product with variants is not listed itself: each variant with a real
     * member deal (lower price or free) gets its own card, named like the deals
     * block ("Polo T-Shirt - Red / XXL"), with its own photo or the main one.
     */
    public function loyaltyProducts(BusinessPublicPage $page, Customer $customer): array
    {
        $products = Product::query()
            ->where('business_id', $page->business_id)
            ->where('is_active', true)
            ->where('loyalty_redeemable', true)
            ->where(fn ($q) => $q->whereNull('loyalty_offer_type')
                ->orWhere('loyalty_offer_type', '!=', ProductLoyaltyPricingService::OFFER_NOT_FOR_SALE))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('parent_product_id')->where(fn ($q) => $q->where('has_variants', false)->orWhereNull('has_variants')))
                ->orWhere(fn ($q) => $q->whereNotNull('parent_product_id')
                    ->whereHas('parent', fn ($q) => $q->where('is_active', true))))
            ->with(['imageFile', 'parent.imageFile'])
            ->orderBy('name')
            ->get();

        return $products->map(function (Product $p) use ($customer) {
            $normal = (float) $p->unit_price;
            $price  = $this->loyaltyPricing->unitPriceFor($p, $customer->customer_type, $normal) ?? $normal;
            $offer  = $p->loyalty_offer_type;
            $parent = $p->parent_product_id ? $p->parent : null;

            // Variants only show when members actually pay less for them
            if ($parent && $offer !== ProductLoyaltyPricingService::OFFER_FREE && $price >= $normal) {
                return null;
            }

            $desc = $p->description ?: $parent?->description;

            return [
                'id'            => $p->id,
                'name'          => $p->name,
                'description'   => $desc ? Str::limit(strip_tags((string) $desc), 160) : null,
                'image_url'     => $p->imageUrl() ?? $parent?->imageUrl(),
                'in_stock'      => (float) $p->stock_quantity > 0,
                'has_variants'  => false,
                'price'         => $normal,
                'member_price'  => $price,
                'is_free'       => $offer === ProductLoyaltyPricingService::OFFER_FREE,
                'label'         => match (true) {
                    $offer === ProductLoyaltyPricingService::OFFER_FREE => 'Free for members',
                    $offer === ProductLoyaltyPricingService::OFFER_PERCENTAGE && (float) $p->loyalty_offer_value > 0
                        => rtrim(rtrim(number_format((float) $p->loyalty_offer_value, 2, '.', ''), '0'), '.') . '% OFF',
                    default => 'Member price',
                },
            ];
        })->filter()->take(self::LOYALTY_LIMIT)->values()->all();
    }

    // ── Complaints ───────────────────────────────────────────────────────────

    public function submitComplaint(BusinessPublicPage $page, Customer $customer, string $subject, string $message): BusinessPageComplaint
    {
        $complaint = BusinessPageComplaint::create([
            'business_id'      => $page->business_id,
            'pos_customer_id'  => $customer->id,
            'customer_name'    => $customer->name,
            'customer_phone'   => $customer->phone,
            'subject'          => Str::limit(trim($subject), BusinessPageComplaint::SUBJECT_MAX, ''),
            'message'          => Str::limit(trim($message), BusinessPageComplaint::MESSAGE_MAX, ''),
            'status'           => BusinessPageComplaint::STATUS_NEW,
            'last_message_at'  => now(),
            'customer_read_id' => 0,
        ]);

        $this->notifyBusiness($complaint, true, $complaint->message);

        return $complaint;
    }

    /** The customer's own complaints, newest activity first, with their conversation and unread count. */
    public function customerComplaints(Customer $customer, int $limit = 20): Collection
    {
        return BusinessPageComplaint::where('business_id', $customer->business_id)
            ->where('pos_customer_id', $customer->id)
            ->with('messages')
            ->withCount(['messages as unread_messages' => fn ($q) => $this->unreadSince($q, BusinessPageComplaintMessage::FROM_BUSINESS, 'customer_read_id')])
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** A complaint of this customer (404 for anyone else's). */
    public function customerComplaint(Customer $customer, int $id): BusinessPageComplaint
    {
        return BusinessPageComplaint::where('business_id', $customer->business_id)
            ->where('pos_customer_id', $customer->id)
            ->findOrFail($id);
    }

    /** Owner side (desktop): complaints of the business, optionally one status. */
    public function businessComplaints(int $businessId, ?string $status = null, int $limit = 200): Collection
    {
        return $this->ownerQuery()
            ->where('business_id', $businessId)
            ->when($status === 'open', fn ($q) => $q->whereIn('status', BusinessPageComplaint::OPEN_STATUSES))
            ->when($status === 'done', fn ($q) => $q->whereIn('status', [BusinessPageComplaint::STATUS_RESOLVED, BusinessPageComplaint::STATUS_CLOSED]))
            ->when($status && isset(BusinessPageComplaint::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'new' THEN 0 WHEN status = 'in_progress' THEN 1 ELSE 2 END")
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** Complaints with what the owner's list shows: customer, unread count and the last message. */
    private function ownerQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $last = fn (string $col) => BusinessPageComplaintMessage::select($col)
            ->whereColumn('complaint_id', 'business_page_complaints.id')
            ->orderByDesc('id')
            ->limit(1);

        return BusinessPageComplaint::query()
            ->select('business_page_complaints.*')
            ->addSelect(['last_body' => $last('body'), 'last_sender' => $last('sender')])
            ->withCount(['messages as unread_messages' => fn ($q) => $this->unreadSince($q, BusinessPageComplaintMessage::FROM_CUSTOMER, 'business_read_id')])
            ->with('customer:id,name,phone');
    }

    /** Messages from `$sender` after the last one the other side has seen. */
    private function unreadSince($query, string $sender, string $readColumn)
    {
        return $query->reorder()
            ->where('sender', $sender)
            ->whereRaw("business_page_complaint_messages.id > COALESCE(business_page_complaints.{$readColumn}, 0)");
    }

    /** One complaint with what the owner's list shows. */
    public function ownerComplaint(int $businessId, int $id): BusinessPageComplaint
    {
        return $this->ownerQuery()->where('business_id', $businessId)->findOrFail($id);
    }

    /** @return array<string, int> complaints per status, plus `open`, `done`, `all` and `unread` (complaints with unread customer messages) */
    public function complaintCounts(int $businessId): array
    {
        $rows = BusinessPageComplaint::where('business_id', $businessId)
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $out = [];
        foreach (array_keys(BusinessPageComplaint::STATUSES) as $s) {
            $out[$s] = (int) ($rows[$s] ?? 0);
        }
        $out['open'] = $out[BusinessPageComplaint::STATUS_NEW] + $out[BusinessPageComplaint::STATUS_IN_PROGRESS];
        $out['done'] = $out[BusinessPageComplaint::STATUS_RESOLVED] + $out[BusinessPageComplaint::STATUS_CLOSED];
        $out['all']  = array_sum(array_map('intval', $rows->all()));
        $out['unread'] = BusinessPageComplaint::where('business_id', $businessId)
            ->where(fn ($q) => $q->whereNull('business_read_id')
                ->orWhereHas('messages', fn ($m) => $this->unreadSince($m, BusinessPageComplaintMessage::FROM_CUSTOMER, 'business_read_id')))
            ->count();

        return $out;
    }

    /** Owner moves a complaint along and / or replies (a reply is a new message). Stamps the resolve time. */
    public function updateComplaint(BusinessPageComplaint $complaint, array $data, ?int $userId = null): BusinessPageComplaint
    {
        if (array_key_exists('status', $data)) {
            $complaint->status = $data['status'];
            $done = in_array($data['status'], [BusinessPageComplaint::STATUS_RESOLVED, BusinessPageComplaint::STATUS_CLOSED], true);
            $complaint->resolved_at = $done ? ($complaint->resolved_at ?? now()) : null;
            $complaint->save();
        }

        $reply = trim((string) ($data['reply'] ?? ''));
        if ($reply !== '') {
            $this->addMessage($complaint, BusinessPageComplaintMessage::FROM_BUSINESS, $reply, $userId);
        }

        return $complaint;
    }

    /**
     * A new message in the conversation. The business replying to a new complaint starts work
     * on it; the customer writing again on a finished one puts it back on the owner's to-do
     * list and rings the desktop bell.
     */
    public function addMessage(BusinessPageComplaint $complaint, string $sender, string $body, ?int $userId = null): BusinessPageComplaintMessage
    {
        $message = $complaint->messages()->create([
            'sender'  => $sender,
            'user_id' => $sender === BusinessPageComplaintMessage::FROM_BUSINESS ? $userId : null,
            'body'    => Str::limit(trim($body), BusinessPageComplaintMessage::BODY_MAX, ''),
        ]);

        $complaint->last_message_at = $message->created_at;
        if ($sender === BusinessPageComplaintMessage::FROM_BUSINESS) {
            // `reply` keeps the latest answer for anything that still reads one reply
            $complaint->reply            = $message->body;
            $complaint->replied_at       = $message->created_at;
            $complaint->business_read_id = $message->id;
            if ($complaint->status === BusinessPageComplaint::STATUS_NEW) {
                $complaint->status = BusinessPageComplaint::STATUS_IN_PROGRESS;
            }
        } else {
            $complaint->customer_read_id = $message->id;
            if (! $complaint->isOpen()) {
                $complaint->status      = BusinessPageComplaint::STATUS_IN_PROGRESS;
                $complaint->resolved_at = null;
            }
        }
        $complaint->save();

        if ($sender === BusinessPageComplaintMessage::FROM_CUSTOMER) {
            $this->notifyBusiness($complaint, false, $message->body);
        }

        return $message;
    }

    /** The conversation, oldest first: the complaint itself, then every message (only those after `$afterId` when given). */
    public function thread(BusinessPageComplaint $complaint, int $afterId = 0): array
    {
        $out = [];
        if ($afterId <= 0) {
            $out[] = [
                'id'         => 0,
                'sender'     => BusinessPageComplaintMessage::FROM_CUSTOMER,
                'body'       => $complaint->message,
                'created_at' => $complaint->created_at?->toIso8601String(),
            ];
        }
        foreach ($complaint->messages()->where('id', '>', max(0, $afterId))->get() as $m) {
            $out[] = $this->fmtMessage($m);
        }

        return $out;
    }

    public function fmtMessage(BusinessPageComplaintMessage $m): array
    {
        return [
            'id'         => $m->id,
            'sender'     => $m->sender,
            'body'       => $m->body,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    /** One side opened the conversation: everything up to now counts as read for it. */
    public function markRead(BusinessPageComplaint $complaint, string $side): void
    {
        $col = $side === BusinessPageComplaintMessage::FROM_BUSINESS ? 'business_read_id' : 'customer_read_id';
        $complaint->forceFill([$col => (int) $complaint->messages()->max('id')])->saveQuietly();
    }

    private function notifyBusiness(BusinessPageComplaint $complaint, bool $isNew, string $text): void
    {
        try {
            app(\Modules\Pos\Services\PosNotificationService::class)->notifyPageComplaint($complaint, $isNew, $text);
        } catch (\Throwable $e) {
            // The customer's message is saved either way; a failed bell must not lose it
            report($e);
        }
    }

    /** A complaint in the shape the desktop client reads. */
    public function fmtComplaint(BusinessPageComplaint $c): array
    {
        $attrs = $c->getAttributes();
        // Lists load these in one query (ownerQuery); a lone complaint works them out here
        $unread = array_key_exists('unread_messages', $attrs)
            ? (int) $attrs['unread_messages']
            : $c->messages()->where('sender', BusinessPageComplaintMessage::FROM_CUSTOMER)
                ->where('id', '>', (int) $c->business_read_id)->count();
        if (! array_key_exists('last_body', $attrs)) {
            $last = $c->messages()->reorder()->orderByDesc('id')->first(['body', 'sender']);
            $attrs['last_body']   = $last?->body;
            $attrs['last_sender'] = $last?->sender;
        }

        return [
            'id'              => $c->id,
            'subject'         => $c->subject,
            'message'         => $c->message,
            'status'          => $c->status,
            'status_label'    => $c->statusLabel(),
            'reply'           => $c->reply,
            'replied_at'      => $c->replied_at?->toIso8601String(),
            'resolved_at'     => $c->resolved_at?->toIso8601String(),
            'created_at'      => $c->created_at?->toIso8601String(),
            'last_message_at' => ($c->last_message_at ?? $c->created_at)?->toIso8601String(),
            'last_message'    => $attrs['last_body'] ?? $c->message,
            'last_sender'     => $attrs['last_sender'] ?? BusinessPageComplaintMessage::FROM_CUSTOMER,
            // The complaint itself counts as unread until the owner first opens it
            'unread'          => $unread + ($c->business_read_id === null ? 1 : 0),
            'customer'        => [
                'id'    => $c->pos_customer_id,
                'name'  => $c->customer?->name ?? $c->customer_name,
                'phone' => $c->customer?->phone ?? $c->customer_phone,
            ],
        ];
    }

    /**
     * Owner side (desktop): who sent a complaint - their details, every complaint they sent
     * and their POS purchase history, so the owner has the full picture before replying.
     */
    public function complaintCustomer(BusinessPageComplaint $complaint, int $salesLimit = 30): array
    {
        $businessId = (int) $complaint->business_id;
        $customer   = $complaint->pos_customer_id
            ? Customer::where('business_id', $businessId)->find($complaint->pos_customer_id)
            : null;

        // A deleted customer keeps their complaints (matched by phone); purchases need the customer row
        $complaints = $this->ownerQuery()->where('business_id', $businessId)
            ->when($customer,
                fn ($q) => $q->where('pos_customer_id', $customer->id),
                fn ($q) => $q->whereNull('pos_customer_id')->where('customer_phone', $complaint->customer_phone))
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $sales = collect();
        $stats = ['sales_count' => 0, 'total_spent' => 0.0, 'outstanding' => 0.0, 'last_sale_at' => null, 'first_sale_at' => null];

        if ($customer) {
            $done = Sale::where('business_id', $businessId)->where('pos_customer_id', $customer->id)->where('status', Sale::STATUS_COMPLETED);
            $agg  = (clone $done)->selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as spent, MIN(sold_at) as first_at, MAX(sold_at) as last_at')->first();
            $stats = [
                'sales_count'   => (int) $agg->n,
                'total_spent'   => round((float) $agg->spent, 2),
                'outstanding'   => round((float) (clone $done)->where('payment_method', Sale::PAYMENT_CREDIT)->selectRaw('COALESCE(SUM(total - amount_paid), 0) as o')->value('o'), 2),
                'last_sale_at'  => $agg->last_at ? \Illuminate\Support\Carbon::parse($agg->last_at)->toIso8601String() : null,
                'first_sale_at' => $agg->first_at ? \Illuminate\Support\Carbon::parse($agg->first_at)->toIso8601String() : null,
            ];

            $sales = Sale::where('business_id', $businessId)
                ->where('pos_customer_id', $customer->id)
                ->with(['items:id,pos_sale_id,product_name,selling_unit_label,quantity,unit_sell_price,line_total,sort_order', 'branch:id,name'])
                ->orderByDesc('sold_at')->orderByDesc('id')
                ->limit($salesLimit)
                ->get()
                ->map(fn (Sale $s) => [
                    'id'             => $s->id,
                    'sale_number'    => $s->sale_number,
                    'sold_at'        => ($s->sold_at ?? $s->created_at)?->toIso8601String(),
                    'status'         => $s->status,
                    'payment_method' => $s->payment_method,
                    'channel'        => $s->channel,
                    'branch'         => $s->branch?->name,
                    'total'          => (float) $s->total,
                    'amount_paid'    => (float) $s->amount_paid,
                    'items'          => $s->items->map(fn ($i) => [
                        'name'       => $i->product_name,
                        'unit'       => $i->selling_unit_label,
                        'quantity'   => (float) $i->quantity,
                        'unit_price' => (float) $i->unit_sell_price,
                        'line_total' => (float) $i->line_total,
                    ])->values(),
                ]);
        }

        return [
            'customer' => [
                'id'           => $customer?->id,
                'name'         => $customer?->name ?? $complaint->customer_name,
                'phone'        => $customer?->phone ?? $complaint->customer_phone,
                'email'        => $customer?->email,
                'address'      => $customer?->address,
                'category'     => $customer?->customer_category_id ? $customer->category?->name : null,
                'has_account'  => (bool) $customer?->password,
                'member_since' => $customer?->created_at?->toIso8601String(),
                'exists'       => (bool) $customer,
            ],
            'stats' => $stats + [
                'complaints_count' => $complaints->count(),
                'open_complaints'  => $complaints->filter(fn ($c) => $c->isOpen())->count(),
            ],
            'complaints' => $complaints->map(fn ($c) => $this->fmtComplaint($c))->values(),
            'sales'      => $sales->values(),
        ];
    }

    /** Customers of the business who have an account (signed up on the page or given a password at the POS). */
    public function accountCount(int $businessId): int
    {
        return Customer::where('business_id', $businessId)->whereNotNull('password')->count();
    }

    /**
     * Account holders for the desktop list: contact details, type, when they
     * joined and how many complaints they have open. Newest first.
     */
    public function accountHolders(int $businessId, string $q = '', int $limit = 100): Collection
    {
        $customers = Customer::where('business_id', $businessId)
            ->whereNotNull('password')
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")))
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'name', 'phone', 'email', 'customer_type', 'created_at']);

        $open = BusinessPageComplaint::where('business_id', $businessId)
            ->whereIn('pos_customer_id', $customers->pluck('id'))
            ->whereIn('status', BusinessPageComplaint::OPEN_STATUSES)
            ->selectRaw('pos_customer_id, COUNT(*) as n')
            ->groupBy('pos_customer_id')
            ->pluck('n', 'pos_customer_id');

        return $customers->map(fn (Customer $c) => [
            'id'              => $c->id,
            'name'            => $c->name,
            'phone'           => $c->phone,
            'email'           => $c->email,
            'customer_type'   => $c->customer_type ?: 'retail',
            'created_at'      => $c->created_at?->toIso8601String(),
            'open_complaints' => (int) ($open[$c->id] ?? 0),
        ]);
    }
}
