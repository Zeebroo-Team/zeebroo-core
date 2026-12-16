<?php

namespace Modules\Ecommerce\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\CustomTemplateService;
use Modules\Ecommerce\Services\StoreService;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Desktop Website Design > Quick start > Custom template: download the starter template,
 * upload a developer's template (checked before it is kept), switch it on or off, remove it,
 * and export the website for another server. Gated by the `ecom_access` member permission.
 */
class CustomTemplateApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly StoreService          $stores,
        private readonly CustomTemplateService $templates,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->store($request))]);
    }

    /** The starter template (.zip) set up for this store, with README.md and API.md for the developer. */
    public function starter(Request $request): BinaryFileResponse
    {
        $store = $this->store($request);

        return response()->download($this->templates->starterZip($store), $store->slug . '-starter-template.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** Upload a template .zip (multipart "files[]" or "file"). 201 with the check report when it passes, 422 when it does not. */
    public function upload(Request $request): JsonResponse
    {
        $store = $this->store($request);
        $file  = $request->file('file') ?? ($request->file('files')[0] ?? null);

        if (! $file || ! $file->isValid()) {
            $limit = ini_get('upload_max_filesize') ?: '2M';

            return response()->json([
                'message' => $file
                    ? 'The upload did not finish. The server accepts files up to ' . $limit . 'B - make the template smaller or ask your host to raise the limit.'
                    : 'Choose the template .zip file to upload.',
                'checks'  => [],
            ], 422);
        }

        $result = $this->templates->install($store, $file);
        if (! $result['ok']) {
            return response()->json([
                'message' => 'The template did not pass the checks. Nothing was changed on your website.',
                'checks'  => $result['checks'],
            ], 422);
        }

        // previous: the version this upload replaced (null for the first upload).
        return response()->json(['data' => $this->payload($store->refresh()) + ['previous' => $result['previous'] ?? null]], 201);
    }

    /**
     * { active?: bool, extras?: {chat?: bool, whatsapp?: bool} } - show the custom template on the
     * website (or go back to the built-in design), and switch website extras on or off.
     */
    public function update(Request $request): JsonResponse
    {
        $store     = $this->store($request);
        $validated = $request->validate([
            'active'           => 'required_without:extras|boolean',
            'extras'           => 'required_without:active|array',
            'extras.chat'      => 'sometimes|boolean',
            'extras.whatsapp'  => 'sometimes|boolean',
        ]);

        if (empty($store->custom_template['dir'])) {
            return response()->json(['message' => 'Upload a template first.', 'errors' => ['active' => ['Upload a template first.']]], 422);
        }
        foreach (array_keys(array_filter($validated['extras'] ?? [])) as $extra) {
            if ($why = $this->templates->extraBlocker($store, $extra)) {
                return response()->json(['message' => $why, 'errors' => ['extras.' . $extra => [$why]]], 422);
            }
        }

        if (array_key_exists('extras', $validated)) {
            $this->templates->setExtras($store, $validated['extras']);
        }
        if (array_key_exists('active', $validated)) {
            $this->templates->setActive($store, $validated['active']);
        }

        return response()->json(['data' => $this->payload($store)]);
    }

    public function destroy(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->templates->remove($this->store($request)))]);
    }

    /** The uploaded template as it was sent (to hand back to a developer for changes). */
    public function package(Request $request): BinaryFileResponse|JsonResponse
    {
        $store = $this->store($request);
        $path  = $this->templates->packagePath($store);
        if (! $path) {
            return response()->json(['message' => 'There is no uploaded template.'], 404);
        }

        return response()->download($path, Str::slug($store->custom_template['name'] ?? 'template') . '-' . ($store->custom_template['version'] ?? '1') . '.zip', ['Content-Type' => 'application/zip']);
    }

    /** ?source=custom|builder - the website as a .zip for any web server, using this shop's API. */
    public function export(Request $request): BinaryFileResponse|JsonResponse
    {
        $store     = $this->store($request);
        $validated = $request->validate(['source' => 'nullable|in:custom,builder']);
        $source    = $validated['source'] ?? ($store->custom_template ? 'custom' : 'builder');
        if ($source === 'custom' && empty($store->custom_template['dir'])) {
            return response()->json(['message' => 'There is no uploaded template to export.'], 404);
        }

        return response()->download($this->templates->exportZip($store->load('business'), $source), $store->slug . '-website.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    private function store(Request $request): Store
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'ecom_access');

        return $this->stores->forBusiness($business);
    }

    private function payload(Store $store): array
    {
        $cfg = $this->templates->config($store, false);

        return [
            'template' => $this->templates->info($store),
            'active'   => $store->usesCustomTemplate(),
            'api_url'  => $cfg['api'] . '/' . $store->slug,
            'limits'   => ['max_zip_mb' => CustomTemplateService::MAX_ZIP_BYTES / 1048576, 'server_upload_max' => ini_get('upload_max_filesize')],
        ];
    }
}
