<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryTemplateRequest;
use App\Http\Requests\UpdateCategoryTemplateRequest;
use App\Http\Resources\CategoryTemplateResource;
use App\Models\CategoryTemplate;
use App\Services\CategoryTemplateService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform-owned category templates. index/show are reachable by any
 * authenticated tenant user (routes/api.php — outside the 'superadmin'
 * group) so a tenant can browse "+ Add from templates"; store/update/
 * destroy are superadmin-only (route middleware).
 */
class CategoryTemplateController extends Controller
{
    use ApiResponse;

    public function __construct(private CategoryTemplateService $templates)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->templates->list($request->only([
            'search', 'sortBy', 'sortDesc', 'perPage', 'business_type_id',
        ]));

        return $this->success(
            CategoryTemplateResource::collection($paginator->items()),
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]
        );
    }

    public function show(CategoryTemplate $categoryTemplate): JsonResponse
    {
        return $this->success(new CategoryTemplateResource($categoryTemplate->load('businessTypes')->loadCount('categories')));
    }

    public function store(StoreCategoryTemplateRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $businessTypeIds = $validated['business_type_ids'] ?? [];
        unset($validated['business_type_ids']);

        $template = $this->templates->create($validated, $businessTypeIds);

        return $this->created(new CategoryTemplateResource($template), 'Category template created successfully.');
    }

    public function update(UpdateCategoryTemplateRequest $request, CategoryTemplate $categoryTemplate): JsonResponse
    {
        $validated = $request->validated();
        $businessTypeIds = array_key_exists('business_type_ids', $validated) ? $validated['business_type_ids'] : null;
        unset($validated['business_type_ids']);

        $template = $this->templates->update($categoryTemplate, $validated, $businessTypeIds);

        return $this->success(new CategoryTemplateResource($template), 'Category template updated successfully.');
    }

    public function destroy(CategoryTemplate $categoryTemplate): JsonResponse
    {
        $this->templates->delete($categoryTemplate);

        return $this->noContent('Category template deleted successfully.');
    }
}
