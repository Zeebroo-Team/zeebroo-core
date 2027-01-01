<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\PurchasePrintSetupService;
use Modules\Sales\Services\QuotationTemplateService;

/** Inventory → Print Setup: how purchase orders and GRNs print. */
class PosPurchasePrintSetupApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly PurchasePrintSetupService $setups,
    ) {}

    /** GET purchase-print-setup */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->setups->all($this->businessOrAbort($request))]);
    }

    /** PUT purchase-print-setup - body: { po?: {...}, grn?: {...} } */
    public function update(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_purchasing');

        $rules = $messages = [];
        foreach (PurchasePrintSetupService::KINDS as $kind) {
            foreach ($this->rules($kind) as $key => $rule) {
                $rules["{$kind}.{$key}"] = $rule;
            }
            foreach (QuotationTemplateService::blockMessages() as $key => $message) {
                $messages["{$kind}.{$key}"] = $message;
            }
            $rules[$kind] = ['sometimes', 'array'];
        }
        $data = $request->validate($rules, $messages);

        foreach ($data as $kind => $setup) {
            if ($this->setups->blocksTooLarge((array) ($setup['custom_blocks'] ?? []))) {
                $message = 'The signature images take too much space. Remove one, or use fewer signature blocks.';

                return response()->json(['message' => $message, 'errors' => ["{$kind}.custom_blocks" => [$message]]], 422);
            }
        }
        foreach ($data as $kind => $setup) {
            $this->setups->save($business, $kind, $setup);
        }

        return response()->json(['message' => 'Print setup saved.', 'data' => $this->setups->all($business)]);
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(string $kind): array
    {
        $oneOf = fn (array $allowed) => ['sometimes', 'string', Rule::in($allowed)];
        $rules = [
            'template'    => $oneOf(PurchasePrintSetupService::TEMPLATES),
            'color'       => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'paper'       => $oneOf(array_keys(QuotationTemplateService::PAPERS)),
            'orientation' => $oneOf(['portrait', 'landscape']),
            'hdr_layout'  => $oneOf(PurchasePrintSetupService::HEADER_LAYOUTS),
            'logo_pos'    => $oneOf(PurchasePrintSetupService::LOGO_POSITIONS),
            'lh_enabled'  => ['sometimes', 'boolean'],
            'show'        => ['sometimes', 'array'],
            'custom_html' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (strlen((string) $value) > PurchasePrintSetupService::MAX_HTML_BYTES) {
                    $fail('The custom HTML is too long. Link images from File Manager instead of putting them inside the HTML.');
                }
            }],
        ];
        foreach (PurchasePrintSetupService::margins() as $key => $max) {
            $rules[$key] = ['sometimes', 'nullable', 'integer', 'min:0', 'max:' . $max];
        }
        foreach (PurchasePrintSetupService::SHOW[$kind] as $part) {
            $rules["show.{$part}"] = ['sometimes', 'boolean'];
        }

        return $rules + QuotationTemplateService::blockRules();
    }
}
