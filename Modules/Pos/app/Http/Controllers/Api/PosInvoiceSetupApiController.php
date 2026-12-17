<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Sales\Services\InvoiceAppearanceService;
use Modules\Sales\Services\QuotationTemplateService;

// POS Lite's "Invoice Setup" screen: template (incl. a Custom HTML layout),
// accent color, printer type, paper size, margins, header arrangement and
// custom data blocks (bank details, terms...) for the invoices a POS sale
// generates (Invoice mode). Backed by the same per-business settings the web
// Sales → Invoice Setup page uses (Modules\Sales\Services\InvoiceAppearanceService);
// the web pages print a "custom" template with Classic. Letterhead is
// intentionally out of scope here - POS Lite never reads or writes it.
class PosInvoiceSetupApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly InvoiceAppearanceService $appearance,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json([
            'data' => $this->appearance->forPos($business),
            'templates' => InvoiceAppearanceService::TEMPLATES,
            'color_presets' => InvoiceAppearanceService::COLOR_PRESETS,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $templates = [...array_keys(InvoiceAppearanceService::TEMPLATES), InvoiceAppearanceService::CUSTOM_TEMPLATE];

        $validated = $request->validate([
            'template'      => ['required', 'string', Rule::in($templates)],
            'accent_color'  => ['nullable', 'string', 'max:9'],
            'printer'       => ['sometimes', 'string', Rule::in(InvoiceAppearanceService::PRINTERS)],
            'paper_size'    => ['required', 'string', 'in:a4,a5,letter,legal'],
            'orientation'   => ['required', 'string', 'in:portrait,landscape'],
            'margin_top'    => ['required', 'integer', 'min:0', 'max:80'],
            'margin_bottom' => ['required', 'integer', 'min:0', 'max:80'],
            'margin_left'   => ['required', 'integer', 'min:0', 'max:80'],
            'margin_right'  => ['required', 'integer', 'min:0', 'max:80'],
            'header_layout' => ['required', 'string', 'in:num-left,num-right,num-center'],
            'custom_html'   => ['sometimes', 'nullable', 'string', 'max:' . InvoiceAppearanceService::MAX_CUSTOM_HTML],
            // Custom data blocks; the service cleans each one (same rules as Quotation Setup)
            'custom_blocks'          => ['sometimes', 'nullable', 'array', 'max:' . QuotationTemplateService::MAX_BLOCKS],
            'custom_blocks.*'        => ['array'],
            'custom_blocks.*.id'     => ['nullable', 'string', 'max:40'],
            'custom_blocks.*.title'  => ['nullable', 'string', 'max:80'],
            'custom_blocks.*.html'   => ['nullable', 'string', 'max:' . QuotationTemplateService::MAX_BLOCK_HTML],
            'custom_blocks.*.pos'    => ['nullable', 'string', Rule::in(QuotationTemplateService::BLOCK_POSITIONS)],
            'custom_blocks.*.align'  => ['nullable', 'string', Rule::in(['left', 'center', 'right'])],
            'custom_blocks.*.style'  => ['nullable', 'string', Rule::in(['plain', 'box', 'accent'])],
            'custom_blocks.*.width'  => ['nullable', 'numeric', 'min:10', 'max:100'],
            'custom_blocks.*.size'   => ['nullable', 'numeric', 'min:8', 'max:20'],
            'custom_blocks.*.x'      => ['nullable', 'numeric', 'min:0', 'max:400'],
            'custom_blocks.*.y'      => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'custom_blocks.*.show'   => ['nullable', 'boolean'],
            'custom_blocks.*.border' => ['nullable', 'boolean'],
        ], [
            'custom_html.max' => 'Custom HTML is too long (max 60,000 characters). Link images from File Manager instead of embedding them.',
            'custom_blocks.*.html.max' => 'A custom data block is too long (max 5,000 characters).',
        ]);

        if ($validated['template'] === InvoiceAppearanceService::CUSTOM_TEMPLATE
            && trim((string) ($validated['custom_html'] ?? $this->appearance->forPos($business)['custom_html'])) === '') {
            return response()->json([
                'message' => 'Custom HTML is empty - upload an .html layout or write one with Edit HTML first.',
                'errors' => ['custom_html' => ['Custom HTML is empty.']],
            ], 422);
        }

        $this->appearance->saveForBusiness($business, $validated);

        return response()->json([
            'message' => 'Invoice setup saved.',
            'data' => $this->appearance->forPos($business),
        ]);
    }
}
