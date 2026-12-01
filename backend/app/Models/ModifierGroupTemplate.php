<?php

namespace App\Models;

/**
 * Platform-owned "modifier group template" — super-admin managed, never
 * tenant-scoped (no TenantScope here: templates are global by design).
 * A tenant's own `modifier_groups` rows are real COPIES of a template (see
 * ModifierGroup::template()), never a shared reference — editing a
 * template never touches a tenant's already-copied rows, including the
 * price_adjustment on each copied option, which the tenant can freely
 * customize afterward.
 */
class ModifierGroupTemplate extends BaseModel
{
    protected $fillable = [
        'name',
        'name_km',
        'selection_type',
        'max_selections',
        'is_required',
        'allow_custom_value',
        'custom_suffix',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'max_selections' => 'integer',
        'is_required' => 'boolean',
        'allow_custom_value' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function optionTemplates()
    {
        return $this->hasMany(ModifierOptionTemplate::class)->orderBy('sort_order');
    }

    public function businessTypes()
    {
        return $this->belongsToMany(BusinessType::class, 'modifier_group_template_business_type');
    }

    public function groups()
    {
        return $this->hasMany(ModifierGroup::class, 'template_id');
    }
}
