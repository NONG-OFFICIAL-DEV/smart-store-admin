<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CategoryTemplate;
use App\Models\Menu;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CategoryService extends BaseService
{
    public function __construct(CategoryRepositoryInterface $repository)
    {
        parent::__construct($repository);
    }

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateServer($filters);
    }

    /**
     * Hybrid category model: a category is directly owned by exactly one
     * tenant (real tenant_id column) — always the caller's own, never
     * accepted from the request body, same reasoning every other
     * tenant-owned resource in this app follows (Order, Product, etc.).
     */
    public function create(array $data): Category
    {
        $tenantId = $this->currentTenantId(auth()->user());
        if (!$tenantId) {
            abort(422, 'Could not resolve a tenant for this category.');
        }

        $data['tenant_id'] = $tenantId;
        $data['sort_order'] = $this->resolveInsertOrder($data);

        $category = $this->repository->create($data);

        return $category->load('template')->loadCount('products');
    }

    public function update(Category $category, array $data): Category
    {
        $this->resolveUpdateOrder($category, $data);

        $category = $this->repository->update($category, $data);

        return $category->load('template')->loadCount('products');
    }

    public function delete(Category $category): bool
    {
        return $this->repository->delete($category);
    }

    /**
     * "+ Add from templates" — a REAL copy (new row, this tenant's own
     * tenant_id), never a reference to the template. Editing the template
     * afterward never touches this row; template_id is only a breadcrumb
     * back to where it came from.
     */
    public function createFromTemplate(CategoryTemplate $template): Category
    {
        $tenantId = $this->currentTenantId(auth()->user());
        if (!$tenantId) {
            abort(422, 'Could not resolve a tenant for this category.');
        }

        $data = [
            'tenant_id' => $tenantId,
            'template_id' => $template->id,
            'name' => $template->name,
            'name_km' => $template->name_km,
            'icon' => $template->icon,
            'type' => $template->type,
        ];
        $data['sort_order'] = $this->resolveInsertOrder($data);

        $category = $this->repository->create($data);

        return $category->load('template')->loadCount('products');
    }

    /**
     * Bulk "drag the whole list" reorder — distinct from
     * resolveInsertOrder()/resolveUpdateOrder() above, which only ever
     * shuffle siblings around a single category's own create/update.
     * Every id must belong to the same parent (siblings); mixing parents
     * in one call isn't meaningful since sort_order is scoped per parent.
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $index => $id) {
                Category::whereKey($id)->update(['sort_order' => $index]);
            }
        });
    }

    /**
     * products.category_id is restrictOnDelete() — a category with
     * products can never be hard-deleted without first moving them
     * somewhere else. One transaction: reassign, then delete.
     */
    public function deleteWithReassignment(Category $category, string $reassignToId): bool
    {
        if ($reassignToId === $category->id) {
            abort(422, 'Cannot reassign a category\'s products to itself.');
        }

        $target = Category::findOrFail($reassignToId);

        return DB::transaction(function () use ($category, $target) {
            $category->products()->update(['category_id' => $target->id]);

            return $this->repository->delete($category);
        });
    }

    private function currentTenantId($user): ?string
    {
        return $user->ownedTenant?->id
            ?? $user->staff()->withoutGlobalScopes()->first()?->tenant_id;
    }

    /**
     * Categories relevant to this menu's tenant — categories have no
     * direct menu relationship (see CLAUDE.md: the menu_id column/relation
     * on Category never existed at the DB level), so this reinterprets the
     * route through the menu's own tenant_id directly.
     */
    public function byMenu(Menu $menu)
    {
        return Category::where('tenant_id', $menu->tenant_id)
            ->orderBy('sort_order')
            ->get();
    }

    private function resolveInsertOrder(array $data): int
    {
        $parentId = $data['parent_id'] ?? null;
        $requested = $data['sort_order'] ?? null;

        if (is_null($requested)) {
            return (int) $this->siblingsOf($parentId)->max('sort_order') + 1;
        }

        $this->siblingsOf($parentId)
            ->where('sort_order', '>=', $requested)
            ->increment('sort_order');

        return $requested;
    }

    private function resolveUpdateOrder(Category $category, array $data): void
    {
        if (! isset($data['sort_order']) || (int) $data['sort_order'] === (int) $category->sort_order) {
            return;
        }

        $parentId = $data['parent_id'] ?? $category->parent_id;
        $oldOrder = $category->sort_order;
        $newOrder = (int) $data['sort_order'];

        if ($newOrder > $oldOrder) {
            $this->siblingsOf($parentId)
                ->whereBetween('sort_order', [$oldOrder + 1, $newOrder])
                ->where('id', '!=', $category->id)
                ->decrement('sort_order');
        } else {
            $this->siblingsOf($parentId)
                ->whereBetween('sort_order', [$newOrder, $oldOrder - 1])
                ->where('id', '!=', $category->id)
                ->increment('sort_order');
        }
    }

    /**
     * Categories sharing the same parent — a bare where('parent_id', null)
     * matches zero rows in SQL (= NULL is never true), so every top-level
     * (parentless) category's insert/reorder logic silently no-oped: new
     * top-level categories always computed max()+1 against an empty result
     * (always landing on sort_order=1), and reordering never shifted any
     * other top-level sibling.
     */
    private function siblingsOf(?string $parentId): Builder
    {
        return is_null($parentId)
            ? Category::whereNull('parent_id')
            : Category::where('parent_id', $parentId);
    }
}
