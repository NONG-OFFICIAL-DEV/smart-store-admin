<?php

namespace App\Services;

use App\Models\CategoryTemplate;
use App\Repositories\Contracts\CategoryTemplateRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CategoryTemplateService extends BaseService
{
    public function __construct(CategoryTemplateRepositoryInterface $repository)
    {
        parent::__construct($repository);
    }

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateServer($filters);
    }

    public function create(array $data, array $businessTypeIds = []): CategoryTemplate
    {
        return DB::transaction(function () use ($data, $businessTypeIds) {
            $template = $this->repository->create($data);
            $template->businessTypes()->sync($businessTypeIds);

            return $template->load('businessTypes')->loadCount('categories');
        });
    }

    public function update(CategoryTemplate $template, array $data, ?array $businessTypeIds = null): CategoryTemplate
    {
        $template = $this->repository->update($template, $data);

        if ($businessTypeIds !== null) {
            $template->businessTypes()->sync($businessTypeIds);
        }

        return $template->load('businessTypes')->loadCount('categories');
    }

    public function delete(CategoryTemplate $template): bool
    {
        return $this->repository->delete($template);
    }
}
