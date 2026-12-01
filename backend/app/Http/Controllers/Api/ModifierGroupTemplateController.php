<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreModifierGroupTemplateRequest;
use App\Http\Requests\UpdateModifierGroupTemplateRequest;
use App\Http\Resources\ModifierGroupTemplateResource;
use App\Models\ModifierGroupTemplate;
use App\Services\ModifierGroupTemplateService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform-owned modifier group templates. index/show are reachable by
 * any authenticated tenant user (routes/api.php — outside the
 * 'superadmin' group) so a tenant can browse "+ Add from templates";
 * store/update/destroy are superadmin-only (route middleware).
 */
class ModifierGroupTemplateController extends Controller
{
    use ApiResponse;

    public function __construct(private ModifierGroupTemplateService $templates)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->templates->list($request->only([
            'search', 'sortBy', 'sortDesc', 'perPage', 'business_type_id',
        ]));

        return $this->success(
            ModifierGroupTemplateResource::collection($paginator->items()),
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]
        );
    }

    public function show(ModifierGroupTemplate $modifierGroupTemplate): JsonResponse
    {
        return $this->success(new ModifierGroupTemplateResource(
            $modifierGroupTemplate->load(['businessTypes', 'optionTemplates'])->loadCount('groups')
        ));
    }

    public function store(StoreModifierGroupTemplateRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $businessTypeIds = $validated['business_type_ids'] ?? [];
        unset($validated['business_type_ids']);

        $template = $this->templates->create($validated, $businessTypeIds);

        return $this->created(new ModifierGroupTemplateResource($template), 'Modifier group template created successfully.');
    }

    public function update(UpdateModifierGroupTemplateRequest $request, ModifierGroupTemplate $modifierGroupTemplate): JsonResponse
    {
        $validated = $request->validated();
        $businessTypeIds = array_key_exists('business_type_ids', $validated) ? $validated['business_type_ids'] : null;
        unset($validated['business_type_ids']);

        $template = $this->templates->update($modifierGroupTemplate, $validated, $businessTypeIds);

        return $this->success(new ModifierGroupTemplateResource($template), 'Modifier group template updated successfully.');
    }

    public function destroy(ModifierGroupTemplate $modifierGroupTemplate): JsonResponse
    {
        $this->templates->delete($modifierGroupTemplate);

        return $this->noContent('Modifier group template deleted successfully.');
    }
}
