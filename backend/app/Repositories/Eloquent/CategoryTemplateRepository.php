<?php

namespace App\Repositories\Eloquent;

use App\Models\CategoryTemplate;
use App\Repositories\Contracts\CategoryTemplateRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;

class CategoryTemplateRepository extends BaseRepository implements CategoryTemplateRepositoryInterface
{
    protected array $searchable = ['name'];

    public function __construct(CategoryTemplate $model)
    {
        parent::__construct($model);
    }

    public function query(): Builder
    {
        return $this->model->newQuery()->with('businessTypes')->withCount('categories');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        if (!empty($filters['business_type_id'])) {
            $businessTypeId = $filters['business_type_id'];
            $query->whereHas('businessTypes', fn ($q) => $q->where('business_types.id', $businessTypeId));
        }
    }

    protected function applySort(Builder $query, ?string $sortBy, bool|string $sortDesc = false): void
    {
        $query->orderBy($sortBy ?: 'sort_order', filter_var($sortDesc, FILTER_VALIDATE_BOOLEAN) ? 'desc' : 'asc');
    }
}
