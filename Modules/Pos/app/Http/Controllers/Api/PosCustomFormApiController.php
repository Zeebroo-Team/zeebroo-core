<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Models\PosCashier;
use Modules\Pos\Services\PosCustomFormService;

/**
 * Custom Form Manager (desktop account menu): forms the business designs for
 * installments, job orders, service bookings and customers.
 *
 * GET    /custom-forms                  forms + built-in templates + business name/logo
 * GET    /custom-forms/{id}             one form
 * POST   /custom-forms                  new form (blank, from a layout, or from `preset`)
 * PUT    /custom-forms/{id}             save the form (layout cleaned by the service)
 * POST   /custom-forms/{id}/duplicate   copy of a form
 * DELETE /custom-forms/{id}             delete a form
 *
 * Anyone in the business can read the forms (they fill them in). Changing them
 * needs the `custom_forms_access` member permission (owners and admins always pass).
 */
class PosCustomFormApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly PosCustomFormService $service) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => $this->service->payload($business, $this->canEdit($request, $business))]);
    }

    public function show(Request $request, int $form): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => $this->service->present($this->service->find($business, $form))]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'custom_forms_access');

        $data = $this->validated($request, creating: true);
        $form = $this->service->create($business, $data, $this->userId($request));

        return response()->json(['data' => $this->service->present($form), 'message' => 'Form created.'], 201);
    }

    public function update(Request $request, int $form): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'custom_forms_access');

        $model = $this->service->find($business, $form);
        $model = $this->service->update($model, $this->validated($request, creating: false), $this->userId($request));

        return response()->json(['data' => $this->service->present($model), 'message' => 'Form saved.']);
    }

    public function duplicate(Request $request, int $form): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'custom_forms_access');

        $copy = $this->service->duplicate($this->service->find($business, $form), $this->userId($request));

        return response()->json(['data' => $this->service->present($copy), 'message' => 'Form copied.'], 201);
    }

    public function destroy(Request $request, int $form): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'custom_forms_access');

        $this->service->delete($this->service->find($business, $form));

        return response()->json(['message' => 'Form deleted.']);
    }

    private function validated(Request $request, bool $creating): array
    {
        $fromPreset = $creating && $request->filled('preset');

        $request->validate([
            'name' => [$creating && ! $fromPreset ? 'required' : 'sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'purpose' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(PosCustomFormService::PURPOSES))],
            'preset' => ['sometimes', 'nullable', 'string', 'max:40'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'settings' => ['sometimes', 'nullable', 'array'],
            'sections' => ['sometimes', 'nullable', 'array', 'max:'.PosCustomFormService::MAX_SECTIONS],
            'sections.*.fields' => ['sometimes', 'nullable', 'array'],
        ], [
            'name.required' => 'Give the form a name.',
            'sections.max' => 'A form can have up to '.PosCustomFormService::MAX_SECTIONS.' sections.',
        ]);

        $keys = ['name', 'description', 'purpose', 'is_default', 'is_active', 'settings', 'sections'];
        if ($creating) {
            $keys[] = 'preset';
        }

        return $request->only($keys);
    }

    private function canEdit(Request $request, Business $business): bool
    {
        $member = $this->resolveMember($request, $business);

        return $member === null || $member->hasPermission('custom_forms_access');
    }

    private function userId(Request $request): ?int
    {
        $user = $request->user();

        return $user === null || $user instanceof PosCashier ? null : (int) $user->id;
    }
}
