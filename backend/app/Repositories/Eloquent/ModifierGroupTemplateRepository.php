<?php

namespace App\Repositories\Eloquent;

use App\Models\ModifierGroupTemplate;
use App\Repositories\Contracts\ModifierGroupTemplateRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;

class ModifierGroupTemplateRepository extends BaseRepository implements ModifierGroupTemplateRepositoryInterface
{
    protected array $searchable = ['name'];

    public function __construct(ModifierGroupTemplate $model)
    {
        parent::__construct($model);
    }

    public function query(): Builder
    {
        return $this->model->newQuery()->with(['businessTypes', 'optionTemplates'])->withCount('groups');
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
