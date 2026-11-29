<?php

namespace App\Models;

/**
 * Platform-owned "category template" — super-admin managed, never
 * tenant-scoped (no TenantScope here: templates are global by design).
 * A tenant's own `categories` rows are real COPIES of a template (see
 * Category::template()), never a shared reference — editing a template
 * never touches a tenant's already-copied rows.
 */
class CategoryTemplate extends BaseModel
{
    protected $fillable = [
        'name',
        'name_km',
        'icon',
        // food | drink | dessert | alcohol | other
        'type',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function businessTypes()
    {
        return $this->belongsToMany(BusinessType::class, 'category_template_business_type');
    }

    public function categories()
    {
        return $this->hasMany(Category::class, 'template_id');
    }
}
