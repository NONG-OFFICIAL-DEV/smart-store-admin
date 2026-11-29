<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\CategoryTemplate;
use App\Models\Menu;
use App\Services\CategoryService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    use ApiResponse;

    public function __construct(private CategoryService $categories)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->categories->list($request->only([
            'search', 'sortBy', 'sortDesc', 'perPage', 'business_type_id', 'is_system',
        ]));

        return $this->success(
            CategoryResource::collection($paginator->items()),
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated());

        return $this->created(new CategoryResource($category), 'Category created successfully.');
    }

    public function show(Category $category): JsonResponse
    {
        return $this->success(new CategoryResource($category->load('template')->loadCount('products')));
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category = $this->categories->update($category, $request->validated());

        return $this->success(new CategoryResource($category), 'Category updated successfully.');
    }

    /**
     * "+ Add from templates" — copies a platform category_templates row
     * into the caller's own categories (see CategoryService::
     * createFromTemplate()). No request body: the template's
     * name/icon/type come across as-is, editable afterward like any
     * other category.
     */
    public function storeFromTemplate(CategoryTemplate $categoryTemplate): JsonResponse
    {
        $category = $this->categories->createFromTemplate($categoryTemplate);

        return $this->created(new CategoryResource($category), 'Category created from template successfully.');
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->categories->delete($category);

        return $this->noContent('Category deleted successfully.');
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['uuid'],
        ]);

        $this->categories->reorder($validated['ordered_ids']);

        return $this->success(null, 'Categories reordered successfully.');
    }

    public function destroyWithReassignment(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'reassign_to' => ['required', 'uuid', 'exists:categories,id'],
        ]);

        $this->categories->deleteWithReassignment($category, $validated['reassign_to']);

        return $this->noContent('Category deleted and products reassigned successfully.');
    }

    /**
     * GET /menus/{menu}/categories — see CategoryService::byMenu() for why
     * this is reinterpreted through the menu's tenant rather than a direct
     * (never-existent) menu_id relationship.
     */
    public function byMenu(Menu $menu): JsonResponse
    {
        return $this->success(CategoryResource::collection($this->categories->byMenu($menu)));
    }
}
