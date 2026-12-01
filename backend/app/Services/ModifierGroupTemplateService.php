<?php

namespace App\Services;

use App\Models\ModifierGroupTemplate;
use App\Models\ModifierOptionTemplate;
use App\Repositories\Contracts\ModifierGroupTemplateRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ModifierGroupTemplateService extends BaseService
{
    public function __construct(ModifierGroupTemplateRepositoryInterface $repository)
    {
        parent::__construct($repository);
    }

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateServer($filters);
    }

    public function create(array $data, array $businessTypeIds = []): ModifierGroupTemplate
    {
        return DB::transaction(function () use ($data, $businessTypeIds) {
            $options = $data['options'] ?? [];
            unset($data['options']);

            $template = $this->repository->create($data);
            $template->businessTypes()->sync($businessTypeIds);
            $this->syncOptionTemplates($template, $options);

            return $template->load(['businessTypes', 'optionTemplates'])->loadCount('groups');
        });
    }

    public function update(ModifierGroupTemplate $template, array $data, ?array $businessTypeIds = null): ModifierGroupTemplate
    {
        return DB::transaction(function () use ($template, $data, $businessTypeIds) {
            $options = array_key_exists('options', $data) ? $data['options'] : null;
            unset($data['options']);

            $template = $this->repository->update($template, $data);

            if ($businessTypeIds !== null) {
                $template->businessTypes()->sync($businessTypeIds);
            }

            if ($options !== null) {
                $this->syncOptionTemplates($template, $options);
            }

            return $template->load(['businessTypes', 'optionTemplates'])->loadCount('groups');
        });
    }

    public function delete(ModifierGroupTemplate $template): bool
    {
        return $this->repository->delete($template);
    }

    /**
     * Full-list diff/replace, same semantics as
     * ModifierGroupService::syncOptions() — no order history to protect
     * here (templates are never directly referenced by a past order the
     * way a live ModifierOption can be via order_item_modifiers), so
     * removed rows are hard-deleted, no soft-hide fallback needed.
     */
    private function syncOptionTemplates(ModifierGroupTemplate $template, array $options): void
    {
        $keepIds = [];

        foreach ($options as $index => $option) {
            $attributes = [
                'modifier_group_template_id' => $template->id,
                'name' => $option['name'],
                'price_adjustment' => $option['price_adjustment'] ?? 0,
                'is_default' => $option['is_default'] ?? false,
                'sort_order' => $option['sort_order'] ?? $index,
            ];

            $existing = !empty($option['id']) ? $template->optionTemplates()->find($option['id']) : null;

            if ($existing) {
                $existing->update($attributes);
                $keepIds[] = $existing->id;
            } else {
                $keepIds[] = $template->optionTemplates()->create($attributes)->id;
            }
        }

        ModifierOptionTemplate::where('modifier_group_template_id', $template->id)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }
}
