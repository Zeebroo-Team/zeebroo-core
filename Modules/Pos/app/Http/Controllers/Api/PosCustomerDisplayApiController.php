<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\PosCustomerDisplayService;

/**
 * Customer display (second monitor) design for the desktop POS.
 *
 * GET  /customer-display        design + business name, logo and money format
 * PUT  /customer-display        save the design (cleaned by the service)
 * POST /customer-display/media  upload one picture or video (field files[] or file)
 */
class PosCustomerDisplayApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly PosCustomerDisplayService $service) {}

    public function show(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => $this->service->payload($business)]);
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessCanDesign($request, $business);

        $request->validate([
            'mode' => ['nullable', 'string', 'in:normal,self_order'],
            'theme' => ['nullable', 'array'],
            'cart' => ['nullable', 'array'],
            'screens' => ['nullable', 'array'],
            'slideshow' => ['nullable', 'array'],
            'slideshow.items' => ['nullable', 'array', 'max:'.PosCustomerDisplayService::MAX_SLIDES],
            'self_order' => ['nullable', 'array'],
        ], [
            'slideshow.items.max' => 'The slideshow can hold up to '.PosCustomerDisplayService::MAX_SLIDES.' pictures and videos.',
        ]);

        $this->service->update($business, $request->only(['mode', 'theme', 'cart', 'screens', 'slideshow', 'idle', 'self_order']));

        return response()->json(['data' => $this->service->payload($business), 'message' => 'Customer display saved.']);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessCanDesign($request, $business);

        $file = $request->file('file') ?? ($request->file('files')[0] ?? null);
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Choose a picture or video to upload.']);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        $isVideo = in_array($ext, PosCustomerDisplayService::VIDEO_EXT, true);
        $allowed = array_merge(PosCustomerDisplayService::IMAGE_EXT, PosCustomerDisplayService::VIDEO_EXT);

        validator(['file' => $file], [
            'file' => [
                'file',
                'mimes:'.implode(',', $allowed),
                'max:'.($isVideo ? PosCustomerDisplayService::MAX_VIDEO_KB : PosCustomerDisplayService::MAX_IMAGE_KB),
            ],
        ], [
            'file.mimes' => 'Use a picture (JPG, PNG, WEBP, GIF) or a video (MP4, WEBM).',
            'file.max' => $isVideo
                ? 'Videos can be up to '.(PosCustomerDisplayService::MAX_VIDEO_KB / 1024).' MB.'
                : 'Pictures can be up to '.(PosCustomerDisplayService::MAX_IMAGE_KB / 1024).' MB.',
        ])->validate();

        return response()->json(['data' => $this->service->storeMedia($business, $file)], 201);
    }

    /**
     * Owners and admins always pass. A member needs the Customer Display button, or the
     * Receipt Editor button of the same Configure group (roles made before this screen existed).
     */
    private function abortUnlessCanDesign(Request $request, $business): void
    {
        $member = $this->resolveMember($request, $business);
        if ($member === null || $member->hasPermission('pos_btn_customer_display') || $member->hasPermission('pos_btn_receipt_editor')) {
            return;
        }

        abort(response()->json(['message' => 'You do not have permission to change the customer display.'], 403));
    }
}
