<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelSeason;
use Modules\Hotel\Models\HotelSeasonPrice;
use Modules\Hotel\Models\HotelSpecialPrice;
use Modules\Hotel\Services\HotelCurrencyService;
use Modules\Hotel\Services\HotelRateService;
use Modules\Hotel\Services\HotelSettingsService;
use Modules\Hotel\Services\HotelStockService;

/** Room types, seasonal rates, packages, and the services and items guests can ask for. */
class RateApiController extends HotelApiController
{
    public function __construct(private readonly HotelRateService $rates, private readonly HotelSettingsService $settings, private readonly HotelCurrencyService $currencies, private readonly HotelStockService $stock) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $id = $business->id;
        $items = HotelChargeItem::where('business_id', $id)->orderBy('name')->get();
        $withGuests = $this->stock->withGuests($items->where('track_stock', true)->modelKeys());

        return response()->json(['data' => [
            'types'    => HotelRoomType::where('business_id', $id)->orderBy('price_per_night')->orderBy('name')->get()->map($this->formatType(...)),
            'seasons'  => HotelSeason::with('prices')->where('business_id', $id)->orderBy('start_date')->get()->map($this->formatSeason(...)),
            'packages' => HotelPackage::where('business_id', $id)->orderBy('price')->orderBy('name')->get()->map($this->formatPackage(...)),
            'extras'   => $items->map(fn (HotelChargeItem $i) => $this->formatItem($i, $withGuests[$i->id] ?? 0)),
            'billing'  => $this->settings->get($business),
            'currency' => $this->formatCurrency($business),
            // Special prices of tonight (empty night filler)
            'tonight'  => HotelSpecialPrice::where('business_id', $id)->where('night', $this->today($request))->get()
                ->map(fn (HotelSpecialPrice $p) => ['room_type_id' => $p->room_type_id, 'price' => (float) $p->price]),
        ]]);
    }

    /** Service charge, taxes and the text on the printed bill. */
    public function updateBilling(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $this->settings->save($business, $request->validate([
            'service_percent' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'tax_rule_ids'    => ['present', 'array'],
            'tax_rule_ids.*'  => ['string', 'max:36'],
            'tax_number'      => ['nullable', 'string', 'max:60'],
            'note'            => ['nullable', 'string', 'max:200'],
        ], [], ['service_percent' => 'service charge']));

        return response()->json(['data' => $this->settings->get($business)]);
    }

    /** Today's price of 1 USD and 1 EUR. An empty one is switched off. */
    public function updateCurrencies(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $rule = ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:99999999'];
        $this->currencies->save($business, $request->validate(['rates' => ['required', 'array'], 'rates.USD' => $rule, 'rates.EUR' => $rule],
            [], ['rates.USD' => 'USD rate', 'rates.EUR' => 'EUR rate'])['rates']);

        return response()->json(['data' => $this->formatCurrency($business)]);
    }

    /** @return array{codes: list<string>, rates: object} */
    private function formatCurrency(Business $business): array
    {
        return ['codes' => $this->currencies->codes($business), 'rates' => (object) $this->currencies->rates($business)];
    }

    // ── Room types ──────────────────────────────────────────────────────────
    public function storeType(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $type = HotelRoomType::create($this->validatedType($request, $business) + ['business_id' => $business->id]);

        return response()->json(['data' => $this->formatType($type)], 201);
    }

    public function updateType(Request $request, int $type): JsonResponse
    {
        $business = $this->business($request);
        $model = HotelRoomType::where('business_id', $business->id)->findOrFail($type);
        $model->update($this->validatedType($request, $business, $model));

        return response()->json(['data' => $this->formatType($model)]);
    }

    public function destroyType(Request $request, int $type): JsonResponse
    {
        $this->rates->deleteType(HotelRoomType::where('business_id', $this->business($request)->id)->findOrFail($type));

        return response()->json(['success' => true]);
    }

    // ── Seasons ─────────────────────────────────────────────────────────────
    public function storeSeason(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $season = $this->rates->saveSeason($business, $this->validatedSeason($request, $business));

        return response()->json(['data' => $this->formatSeason($season)], 201);
    }

    public function updateSeason(Request $request, int $season): JsonResponse
    {
        $business = $this->business($request);
        $model = HotelSeason::where('business_id', $business->id)->findOrFail($season);

        return response()->json(['data' => $this->formatSeason($this->rates->saveSeason($business, $this->validatedSeason($request, $business), $model))]);
    }

    public function destroySeason(Request $request, int $season): JsonResponse
    {
        HotelSeason::where('business_id', $this->business($request)->id)->findOrFail($season)->delete();

        return response()->json(['success' => true]);
    }

    // ── Packages ────────────────────────────────────────────────────────────
    public function storePackage(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $package = HotelPackage::create($this->validatedPackage($request, $business) + ['business_id' => $business->id]);

        return response()->json(['data' => $this->formatPackage($package)], 201);
    }

    public function updatePackage(Request $request, int $package): JsonResponse
    {
        $business = $this->business($request);
        $model = HotelPackage::where('business_id', $business->id)->findOrFail($package);
        $model->update($this->validatedPackage($request, $business, $model));

        return response()->json(['data' => $this->formatPackage($model)]);
    }

    public function destroyPackage(Request $request, int $package): JsonResponse
    {
        HotelPackage::where('business_id', $this->business($request)->id)->findOrFail($package)->delete();

        return response()->json(['success' => true]);
    }

    // ── Services and items ──────────────────────────────────────────────────
    public function storeItem(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $item = $this->saveItem($request, $business, new HotelChargeItem(['business_id' => $business->id]));

        return response()->json(['data' => $this->formatItem($item)], 201);
    }

    public function updateItem(Request $request, int $item): JsonResponse
    {
        $business = $this->business($request);
        $model = $this->saveItem($request, $business, HotelChargeItem::where('business_id', $business->id)->findOrFail($item));

        return response()->json(['data' => $this->formatItem($model, $this->stock->withGuests([$model->id])[$model->id] ?? 0)]);
    }

    private function saveItem(Request $request, Business $business, HotelChargeItem $item): HotelChargeItem
    {
        [$data, $stock] = $this->validatedItem($request, $business, $item->exists ? $item : null);

        return DB::transaction(function () use ($request, $item, $data, $stock): HotelChargeItem {
            $item->fill($data)->save();
            if ($stock) {
                $this->stock->setUp($item, $stock, $this->by($request));
            }

            return $item;
        });
    }

    public function destroyItem(Request $request, int $item): JsonResponse
    {
        HotelChargeItem::where('business_id', $this->business($request)->id)->findOrFail($item)->delete();

        return response()->json(['success' => true]);
    }

    // ── Checks ──────────────────────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function validatedType(Request $request, Business $business, ?HotelRoomType $type = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60',
                Rule::unique('hotel_room_types', 'name')->where('business_id', $business->id)->ignore($type?->id)],
            'max_guests'      => ['required', 'integer', 'min:1', 'max:100'],
            'price_per_night' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'included_guests'   => ['nullable', 'integer', 'min:1', 'lte:max_guests'], // an older app does not send these two
            'extra_guest_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'description'     => ['nullable', 'string', 'max:1000'],
        ], ['name.unique' => 'You already have a room type with this name.', 'included_guests.lte' => 'The guests in the room price cannot be more than the number of guests.'], [
            'included_guests'   => 'guests in the room price',
            'extra_guest_price' => 'extra guest price',
            'max_guests'      => 'number of guests',
            'price_per_night' => 'price per night',
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedSeason(Request $request, Business $business): array
    {
        return $request->validate([
            'name'                     => ['required', 'string', 'max:80'],
            'start_date'               => ['required', 'date_format:Y-m-d'],
            'end_date'                 => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'prices'                   => ['required', 'array', 'min:1'],
            'prices.*.room_type_id'    => ['required', 'integer', 'distinct', Rule::exists('hotel_room_types', 'id')->where('business_id', $business->id)],
            'prices.*.price_per_night' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [
            'end_date.after_or_equal'      => 'The last night cannot be before the first night.',
            'prices.required'              => 'Enter a price for at least one room type.',
            'prices.*.room_type_id.exists' => 'One of the room types was deleted. Close this window and try again.',
        ], [
            'start_date'               => 'first night',
            'end_date'                 => 'last night',
            'prices.*.price_per_night' => 'price per night',
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedPackage(Request $request, Business $business, ?HotelPackage $package = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80',
                Rule::unique('hotel_packages', 'name')->where('business_id', $business->id)->ignore($package?->id)],
            'price'       => ['required', 'numeric', 'min:0', 'max:999999999'],
            'charge_per'  => ['required', Rule::in(HotelPackage::CHARGE_PER)],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['name.unique' => 'You already have a package with this name.'], ['price' => 'extra price']);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>|null} the item, and its stock (null from an older app) */
    private function validatedItem(Request $request, Business $business, ?HotelChargeItem $item = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80',
                Rule::unique('hotel_charge_items', 'name')->where('business_id', $business->id)->ignore($item?->id)],
            'kind'  => ['nullable', Rule::in(HotelChargeItem::KINDS)], // an older app does not send it
            'price' => [Rule::requiredIf(($request->input('kind') ?? $item?->kind ?? 'paid') === 'paid'), 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'track_stock' => ['nullable', 'boolean'],
            'stock'       => [Rule::requiredIf($request->boolean('track_stock') && ! $item?->track_stock), 'nullable', 'integer', 'min:0', 'max:'.HotelChargeItem::STOCK_MAX],
            'low_stock'   => ['nullable', 'integer', 'min:0', 'max:'.HotelChargeItem::STOCK_MAX],
        ], ['stock.required' => 'Enter how many are in the hotel now.', 'name.unique' => 'You already have a service or item with this name.']);
        $kind = $data['kind'] ?? $item?->kind ?? 'paid';

        return [
            ['name' => $data['name'], 'kind' => $kind, 'price' => $kind === 'free' ? 0 : ($data['price'] ?? 0)],
            isset($data['track_stock']) ? ['track_stock' => (bool) $data['track_stock'], 'stock' => $data['stock'] ?? null, 'low_stock' => $data['low_stock'] ?? null] : null,
        ];
    }

    // ── Answers ─────────────────────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function formatType(HotelRoomType $t): array
    {
        return [
            'id'              => (int) $t->id,
            'name'            => $t->name,
            'max_guests'      => (int) $t->max_guests,
            'price_per_night' => (float) $t->price_per_night,
            'included_guests'   => $t->included_guests, // null: all
            'extra_guest_price' => $t->extra_guest_price === null ? null : (float) $t->extra_guest_price, // null: free
            'description'     => $t->description,
        ];
    }

    /** @return array<string, mixed> */
    private function formatSeason(HotelSeason $s): array
    {
        return [
            'id'         => (int) $s->id,
            'name'       => $s->name,
            'start_date' => $s->start_date->format('Y-m-d'),
            'end_date'   => $s->end_date->format('Y-m-d'),
            'prices'     => $s->prices->map(fn (HotelSeasonPrice $p) => [
                'room_type_id'    => $p->room_type_id,
                'price_per_night' => (float) $p->price_per_night,
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function formatPackage(HotelPackage $p): array
    {
        return [
            'id'          => (int) $p->id,
            'name'        => $p->name,
            'price'       => (float) $p->price,
            'charge_per'  => $p->charge_per,
            'description' => $p->description,
        ];
    }

    /** @return array<string, mixed> */
    private function formatItem(HotelChargeItem $i, int $withGuests = 0): array
    {
        return ['id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind, 'price' => (float) $i->price] + $i->stockInfo($withGuests);
    }
}
