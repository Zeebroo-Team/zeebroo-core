<?php

namespace Modules\Business\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessPageComplaint;
use Modules\Business\Models\BusinessPageComplaintMessage;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Business\Services\BusinessPageCustomerService;
use Modules\Business\Services\BusinessPublicPageService;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

/**
 * Desktop (Electron) account menu → Business Profile: manage the business's
 * public single page. Gated by the `business_profile_access` member permission.
 */
class BusinessPublicPageApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly BusinessPublicPageService $pages,
        private readonly BusinessPageCustomerService $customers,
    ) {}

    private function pageBusiness(Request $request): Business
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'business_profile_access');

        return $business;
    }

    /** Rich text fields hold HTML, so the length limit applies to the text the visitor reads. */
    private function visibleTextMax(int $max, string $label): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($max, $label) {
            if (mb_strlen($this->pages->plainText((string) $value)) > $max) {
                $fail("{$label} may not be longer than " . number_format($max) . ' characters.');
            }
        };
    }

    /** The page plus everything the editor needs (options, discounts, campaigns, picked products). */
    public function show(Request $request): JsonResponse
    {
        $business = $this->pageBusiness($request);

        return response()->json(['data' => $this->payload($this->pages->forBusiness($business))]);
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $page     = $this->pages->forBusiness($business);
        $hex      = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $date     = 'nullable|date_format:Y-m-d';

        $validated = $request->validate([
            'slug'                   => ['sometimes', 'required', 'string', 'max:70', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'title'                  => 'sometimes|required|string|max:150',
            'tagline'                => 'nullable|string|max:200',
            'about'                  => ['nullable', 'string', 'max:30000', $this->visibleTextMax(BusinessPublicPage::ABOUT_MAX_CHARS, 'About us')],
            'logo_url'               => 'nullable|url|max:500',
            'background_url'         => 'nullable|url|max:500',
            'template'               => ['sometimes', Rule::in(array_keys(BusinessPublicPage::TEMPLATES))],
            'primary_color'          => $hex,
            'accent_color'           => $hex,
            'background_color'       => $hex,
            'text_color'             => $hex,
            'layout'                 => 'sometimes|nullable|array',
            ...$this->layoutRules('layout.'),
            'sections'             => 'sometimes|array|max:20',
            'sections.*.key'         => ['required', 'string', Rule::in(array_keys(BusinessPublicPage::SECTIONS))],
            'sections.*.visible'     => 'required|boolean',
            'product_ids'            => 'sometimes|array|max:' . BusinessPublicPage::MAX_PRODUCTS,
            'product_ids.*'          => 'integer',
            'discount_ids'           => 'nullable|array|max:500',
            'discount_ids.*'         => 'integer',
            'campaign_ids'           => 'nullable|array|max:200',
            'campaign_ids.*'         => 'integer',
            'banners'                => 'sometimes|array|max:' . BusinessPublicPage::MAX_BANNERS,
            'banners.*.id'           => 'nullable|string|max:20',
            'banners.*.image_url'    => 'required|url|max:500',
            'banners.*.button_link'  => 'nullable|url|max:500',
            'banners.*.starts_at'    => $date,
            'banners.*.ends_at'      => $date . '|after_or_equal:banners.*.starts_at',
            'banners.*.is_active'    => 'sometimes|boolean',
            'phone'                  => 'nullable|string|max:40',
            'whatsapp'               => 'nullable|string|max:40',
            'email'                  => 'nullable|email|max:150',
            'website'                => 'nullable|url|max:300',
            'address'                => 'nullable|string|max:500',
            'opening_hours'          => ['nullable', 'string', 'max:8000', $this->visibleTextMax(BusinessPublicPage::HOURS_MAX_CHARS, 'Opening hours')],
            'map_url'                => ['nullable', 'url', 'max:1000', 'regex:#^https://([a-z0-9-]+\.)*(google\.[a-z.]+|goo\.gl|maps\.app\.goo\.gl)/#i'],
            'social_links'           => 'nullable|array',
            'social_links.facebook'  => 'nullable|url|max:300',
            'social_links.instagram' => 'nullable|url|max:300',
            'social_links.tiktok'    => 'nullable|url|max:300',
            'social_links.youtube'   => 'nullable|url|max:300',
            'social_links.x'         => 'nullable|url|max:300',
            'social_links.linkedin'  => 'nullable|url|max:300',
            'seo_title'              => 'nullable|string|max:160',
            'seo_description'        => 'nullable|string|max:320',
            'is_published'           => 'sometimes|boolean',
            'customer_accounts'      => 'sometimes|boolean',
        ], [
            'slug.regex'                    => 'The web address may only contain lowercase letters, numbers and single dashes.',
            'map_url.regex'                 => 'Paste a Google Maps link (google.com/maps or maps.app.goo.gl).',
            'banners.*.image_url.required'  => 'Every banner needs an image.',
            'banners.*.ends_at.after_or_equal' => 'A banner end date must be on or after its start date.',
            'primary_color.regex'           => 'Pick a colour in #RRGGBB format.',
            'accent_color.regex'            => 'Pick a colour in #RRGGBB format.',
            'background_color.regex'        => 'Pick a colour in #RRGGBB format.',
            'text_color.regex'              => 'Pick a colour in #RRGGBB format.',
        ]);

        if (array_key_exists('slug', $validated) && $this->pages->isReservedSlug($validated['slug'])) {
            return response()->json([
                'message' => 'That web address is reserved. Please pick another one.',
                'errors'  => ['slug' => ['That web address is reserved. Please pick another one.']],
            ], 422);
        }

        if (array_key_exists('slug', $validated)
            && BusinessPublicPage::where('slug', $validated['slug'])->where('id', '!=', $page->id)->exists()) {
            return response()->json([
                'message' => 'That web address is already taken.',
                'errors'  => ['slug' => ['That web address is already taken.']],
            ], 422);
        }

        $page = $this->pages->update($page, $validated);

        return response()->json(['data' => $this->payload($page)]);
    }

    /** Product picker: active main / single products, by name or SKU. */
    public function products(Request $request): JsonResponse
    {
        $business = $this->pageBusiness($request);

        return response()->json(['data' => $this->pages->productOptions($business, trim((string) $request->query('q', '')))->values()]);
    }

    /** Rules for a layout object (part choices and part options) under the given prefix. */
    private function layoutRules(string $prefix): array
    {
        $rules = [];
        foreach (BusinessPublicPage::PARTS as $part => $meta) {
            $rules[$prefix . $part] = ['sometimes', 'string', Rule::in(array_keys($meta['variants']))];
        }
        foreach (BusinessPublicPage::PART_OPTIONS as $key => $opt) {
            $rules[$prefix . $key] = $opt['type'] === 'bool'
                ? 'sometimes|boolean'
                : ['sometimes', Rule::in(array_map('strval', array_keys($opt['choices'])))];
        }

        return $rules;
    }

    /**
     * The editor's unsaved design from the query string: colours, branding, template and
     * layout (sent as a JSON string, since a query string can't hold an object).
     */
    private function previewOverrides(Request $request): array
    {
        if (is_string($request->query('layout'))) {
            $request->merge(['layout' => json_decode($request->query('layout'), true) ?: []]);
        }
        $hex = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        return $request->validate([
            'template'         => ['nullable', Rule::in(array_keys(BusinessPublicPage::TEMPLATES))],
            'primary_color'    => $hex,
            'accent_color'     => $hex,
            'background_color' => $hex,
            'text_color'       => $hex,
            'title'            => 'nullable|string|max:150',
            'tagline'          => 'nullable|string|max:200',
            'logo_url'         => 'nullable|url|max:500',
            'background_url'   => 'nullable|url|max:500',
            'layout'           => 'nullable|array',
            ...$this->layoutRules('layout.'),
        ]);
    }

    /**
     * The real page rendered in every design, for the template picker thumbnails.
     * Colours and branding come from the query (the editor's unsaved values); nothing is saved.
     */
    public function templatePreviews(Request $request): JsonResponse
    {
        $business  = $this->pageBusiness($request);
        $overrides = $this->previewOverrides($request);
        unset($overrides['template']);

        return response()->json([
            'data' => ['pages' => $this->pages->templatePreviews($this->pages->forBusiness($business), $overrides)],
        ]);
    }

    /**
     * One page part (header, hero, card, footer) rendered in every variant for the part
     * picker, or `part=page` for the whole page in the phone preview. Nothing is saved.
     */
    public function partPreviews(Request $request): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $request->validate(['part' => ['required', Rule::in(BusinessPublicPageService::previewParts())]]);
        $overrides = $this->previewOverrides($request);

        return response()->json([
            'data' => ['pages' => $this->pages->partPreviews($this->pages->forBusiness($business), (string) $request->query('part'), $overrides)],
        ]);
    }

    /** Customers who have an account on the page (newest first), searchable by name, phone or email. */
    public function accountCustomers(Request $request): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $q        = trim((string) $request->query('q', ''));

        return response()->json([
            'data'  => $this->customers->accountHolders($business->id, $q)->values(),
            'total' => $this->customers->accountCount($business->id),
        ]);
    }

    /** Complaints customers sent from the public page: `status` = new / in_progress / resolved / closed / open / done / all. */
    public function complaints(Request $request): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $status   = (string) $request->query('status', 'all');

        return response()->json([
            'data'   => $this->customers->businessComplaints($business->id, $status === 'all' ? null : $status)
                ->map(fn (BusinessPageComplaint $c) => $this->customers->fmtComplaint($c))->values(),
            'counts' => $this->customers->complaintCounts($business->id),
        ]);
    }

    /** Move a complaint along the workflow and / or reply to the customer (they see the reply on the page). */
    public function updateComplaint(Request $request, int $complaint): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $row      = BusinessPageComplaint::where('business_id', $business->id)->findOrFail($complaint);

        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(array_keys(BusinessPageComplaint::STATUSES))],
            'reply'  => 'sometimes|nullable|string|max:' . BusinessPageComplaint::REPLY_MAX,
        ]);

        $this->customers->updateComplaint($row, $data, $request->user()?->id);

        return response()->json([
            'data'   => $this->customers->fmtComplaint($this->customers->ownerComplaint($business->id, $row->id)),
            'counts' => $this->customers->complaintCounts($business->id),
        ]);
    }

    /**
     * The conversation of a complaint (only messages after `after` when given, for polling).
     * Opening it marks the customer's messages as read.
     */
    public function complaintMessages(Request $request, int $complaint): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $row      = BusinessPageComplaint::where('business_id', $business->id)->findOrFail($complaint);
        $after    = max(0, (int) $request->query('after', 0));

        $messages = $this->customers->thread($row, $after);
        $this->customers->markRead($row, BusinessPageComplaintMessage::FROM_BUSINESS);

        return response()->json([
            'data'      => $messages,
            'complaint' => $this->customers->fmtComplaint($this->customers->ownerComplaint($business->id, $row->id)),
            'counts'    => $this->customers->complaintCounts($business->id),
        ]);
    }

    /** The business writes in the conversation; the customer sees it on the page. */
    public function sendComplaintMessage(Request $request, int $complaint): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $row      = BusinessPageComplaint::where('business_id', $business->id)->findOrFail($complaint);
        $data     = $request->validate(['body' => 'required|string|max:' . BusinessPageComplaintMessage::BODY_MAX], ['body.required' => 'Write a message first.']);

        $message = $this->customers->addMessage($row, BusinessPageComplaintMessage::FROM_BUSINESS, $data['body'], $request->user()?->id);

        return response()->json([
            'data'      => $this->customers->fmtMessage($message),
            'complaint' => $this->customers->fmtComplaint($this->customers->ownerComplaint($business->id, $row->id)),
            'counts'    => $this->customers->complaintCounts($business->id),
        ], 201);
    }

    /** The customer behind a complaint: details, all their complaints and their POS purchases. */
    public function complaintCustomer(Request $request, int $complaint): JsonResponse
    {
        $business = $this->pageBusiness($request);
        $row      = BusinessPageComplaint::where('business_id', $business->id)->findOrFail($complaint);

        return response()->json(['data' => $this->customers->complaintCustomer($row)]);
    }

    private function payload(BusinessPublicPage $p): array
    {
        $business = $p->business;

        return [
            'page' => [
                'id'              => $p->id,
                'slug'            => $p->slug,
                'url'             => $p->publicUrl(),
                'preview_url'     => $this->pages->previewUrl($p),
                'title'           => $p->title,
                'tagline'         => $p->tagline,
                'about'           => $p->about,
                'logo_url'        => $p->logo_url,
                'background_url'  => $p->background_url,
                'template'        => $p->templateKey(),
                'primary_color'   => $p->primary_color,
                'accent_color'    => $p->accent_color,
                'background_color' => $p->background_color,
                'text_color'      => $p->text_color,
                'layout'          => $p->layout(),
                'sections'        => $p->orderedSections(),
                'product_ids'     => array_values(array_map('intval', (array) ($p->product_ids ?? []))),
                'discount_ids'    => $p->discount_ids,
                'campaign_ids'    => $p->campaign_ids,
                'banners'         => array_values((array) ($p->banners ?? [])),
                'phone'           => $p->phone,
                'whatsapp'        => $p->whatsapp,
                'email'           => $p->email,
                'website'         => $p->website,
                'address'         => $p->address,
                'opening_hours'   => $p->opening_hours,
                'map_url'         => $p->map_url,
                'map_embed_url'   => $this->pages->mapEmbedUrl($p),
                'social_links'    => $p->social_links ?: (object) [],
                'seo_title'       => $p->seo_title,
                'seo_description' => $p->seo_description,
                'is_published'    => $p->is_published,
                'customer_accounts' => (bool) ($p->customer_accounts ?? true),
                'published_at'    => $p->published_at?->toIso8601String(),
                'view_count'      => (int) $p->view_count,
                'updated_at'      => $p->updated_at?->toIso8601String(),
            ],
            'products'  => $this->pages->selectedProducts($p)->values(),
            'discounts' => $this->pages->discounts($p),
            'campaigns' => $this->pages->campaigns($p),
            'currency'  => $this->pages->currency($business),
            'customers' => [
                'accounts'   => $this->customers->accountCount($business->id),
                'complaints' => $this->customers->complaintCounts($business->id),
            ],
            'options'   => [
                // Each template with every part filled in (parts it does not name use the part default)
                'templates'      => collect(BusinessPublicPage::TEMPLATES)->map(fn ($t, $k) => ['key' => $k, 'parts' => BusinessPublicPage::templateParts($k)] + $t)->values(),
                'industries'     => collect(BusinessPublicPage::INDUSTRIES)->map(fn ($name, $k) => ['key' => $k, 'name' => $name])->values(),
                'sections'       => collect(BusinessPublicPage::SECTIONS)->map(fn ($s, $k) => ['key' => $k] + $s)->values(),
                'parts'          => collect(BusinessPublicPage::PARTS)->map(fn ($p, $k) => [
                    'key'         => $k,
                    'name'        => $p['name'],
                    'icon'        => $p['icon'],
                    'description' => $p['description'],
                    'group'       => $p['group'],
                    'default'     => $p['default'],
                    'sections'    => $p['sections'] ?? [],
                    'variants'    => collect($p['variants'])->map(fn ($v, $vk) => ['key' => $vk] + $v)->values(),
                    'options'     => collect(BusinessPublicPage::PART_OPTIONS)->filter(fn ($o) => $o['part'] === $k)
                        ->map(fn ($o, $ok) => [
                            'key'     => $ok,
                            'name'    => $o['name'],
                            'type'    => $o['type'],
                            'default' => $o['default'],
                            'choices' => isset($o['choices']) ? collect($o['choices'])->map(fn ($label, $ck) => ['key' => (string) $ck, 'name' => $label])->values() : null,
                        ])->values(),
                ])->values(),
                'max_banners'    => BusinessPublicPage::MAX_BANNERS,
                'max_products'   => BusinessPublicPage::MAX_PRODUCTS,
                'complaint_statuses' => collect(BusinessPageComplaint::STATUSES)->map(fn ($name, $k) => ['key' => $k, 'name' => $name])->values(),
            ],
        ];
    }
}
