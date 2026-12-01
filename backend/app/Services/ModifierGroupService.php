<?php

namespace App\Services;

use App\Models\ModifierGroup;
use App\Models\ModifierGroupTemplate;
use App\Models\ModifierOption;
use App\Repositories\Contracts\ModifierGroupRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModifierGroupService extends BaseService
{
    public function __construct(
        ModifierGroupRepositoryInterface $repository,
        private TenantResolver $tenantResolver
    ) {
        parent::__construct($repository);
    }

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateServer($filters);
    }

    // Group + every choice save together in one transaction — the editor
    // has a single "Save group" action, not separate group/option requests.
    public function create(array $data, Request $request): ModifierGroup
    {
        $data['tenant_id'] = $this->tenantResolver->resolve($request);

        return DB::transaction(function () use ($data) {
            $group = $this->repository->create($this->groupAttributes($data));
            $this->syncOptions($group, $data['options'] ?? []);

            return $group->load('options');
        });
    }

    public function update(ModifierGroup $modifierGroup, array $data): ModifierGroup
    {
        return DB::transaction(function () use ($modifierGroup, $data) {
            $modifierGroup = $this->repository->update(
                $modifierGroup,
                $this->groupAttributes($data, $modifierGroup)
            );

            if (array_key_exists('options', $data)) {
                $this->syncOptions($modifierGroup, $data['options']);
            }

            return $modifierGroup->load('options');
        });
    }

    public function delete(ModifierGroup $modifierGroup): bool
    {
        return $this->repository->delete($modifierGroup);
    }

    /**
     * "+ Add from templates" — a REAL copy (new tenant-owned group row,
     * new tenant-owned option rows), never a reference to the template.
     * Editing the template afterward never touches this copy — in
     * particular, each copied option's price_adjustment is the template's
     * current starting price at copy time, then belongs entirely to this
     * tenant from that point on (same price-customization guarantee the
     * Category template system gives for color/description).
     *
     * Reuses groupAttributes() so the single/multiple -> max_selections
     * forcing and is_required -> min_selections derivation stay in exactly
     * one place, same as plain create().
     */
    public function createFromTemplate(ModifierGroupTemplate $template, Request $request): ModifierGroup
    {
        $tenantId = $this->tenantResolver->resolve($request);

        return DB::transaction(function () use ($template, $tenantId) {
            // Bool-cast is_required/allow_custom_value rather than trusting
            // them as-is — both are NOT NULL columns on modifier_groups,
            // and a template whose in-memory instance never had these
            // explicitly set (e.g. omitted from the create payload, left
            // to the DB's own column default) would otherwise propagate a
            // literal null here and violate that constraint.
            $data = $this->groupAttributes([
                'name' => $template->name,
                'name_km' => $template->name_km,
                'selection_type' => $template->selection_type ?? 'single',
                'max_selections' => $template->max_selections,
                'is_required' => (bool) $template->is_required,
                'allow_custom_value' => (bool) $template->allow_custom_value,
                'custom_suffix' => $template->custom_suffix,
            ]);
            $data['tenant_id'] = $tenantId;
            $data['template_id'] = $template->id;

            $group = $this->repository->create($data);

            foreach ($template->optionTemplates as $optionTemplate) {
                $group->options()->create([
                    'name' => $optionTemplate->name,
                    'price_adjustment' => $optionTemplate->price_adjustment,
                    'is_default' => $optionTemplate->is_default,
                    'is_available' => true,
                    'sort_order' => $optionTemplate->sort_order,
                    'template_id' => $optionTemplate->id,
                ]);
            }

            return $group->load('options');
        });
    }

    // min_selections is never client-settable — derived from is_required
    // (Required -> 1, Optional -> 0). max_selections is forced to 1 for
    // "single" regardless of what was sent, since the editor never shows a
    // stepper for Pick one in the first place.
    private function groupAttributes(array $data, ?ModifierGroup $existing = null): array
    {
        $selectionType = $data['selection_type'] ?? $existing?->selection_type ?? 'single';
        $isRequired = array_key_exists('is_required', $data)
            ? (bool) $data['is_required']
            : (bool) ($existing?->is_required ?? false);

        $attributes = $data;
        unset($attributes['options']);

        $attributes['min_selections'] = $isRequired ? 1 : 0;
        $attributes['max_selections'] = $selectionType === 'single'
            ? 1
            : ($data['max_selections'] ?? $existing?->max_selections);

        return $attributes;
    }

    // Create/update each submitted choice, then remove whichever existing
    // choices weren't resubmitted (the inline editor sends the full current
    // list every save, same as a form, not incremental patches).
    private function syncOptions(ModifierGroup $group, array $options): void
    {
        $keepIds = [];

        foreach ($options as $index => $option) {
            $attributes = [
                'group_id' => $group->id,
                'name' => $option['name'],
                'price_adjustment' => $option['price_adjustment'] ?? 0,
                'is_available' => $option['is_available'] ?? true,
                'is_default' => $option['is_default'] ?? false,
                'sort_order' => $option['sort_order'] ?? $index,
            ];

            $existing = ! empty($option['id']) ? $group->options()->find($option['id']) : null;

            if ($existing) {
                $existing->update($attributes);
                $keepIds[] = $existing->id;
            } else {
                $keepIds[] = $group->options()->create($attributes)->id;
            }
        }

        $removedIds = $group->options()->whereNotIn('id', $keepIds)->pluck('id');

        foreach ($removedIds as $id) {
            try {
                ModifierOption::whereKey($id)->delete();
            } catch (QueryException $e) {
                // SQLSTATE 23503 — referenced by a past order's line-item
                // snapshot (order_item_modifiers.modifier_option_id is
                // restrictOnDelete). Can't hard-delete without breaking that
                // history, so hide it from future use instead.
                if ($e->getCode() === '23503') {
                    ModifierOption::whereKey($id)->update(['is_available' => false]);
                    continue;
                }

                throw $e;
            }
        }
    }
}
