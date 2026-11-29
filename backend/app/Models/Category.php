<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use App\Models\Scopes\TenantScope;

#[ScopedBy(TenantScope::class)]
class Category extends BaseModel
{
    public $timestamps = false;

    // menu_id was removed from here — CLAUDE.md documented it as a
    // fillable field + belongsTo relation referencing a column that was
    // never added to the categories table. Verified empirically: setting
    // it doesn't silently no-op as previously believed, it throws a real
    // Postgres "column does not exist" QueryException.
    //
    // Hybrid category model: tenant_id is now a REAL column — a category
    // is directly owned by one tenant (see FixOrphanedCategoryTenants,
    // the one-time command that backfilled this from the old
    // category_tenant/is_system scheme). template_id is only a breadcrumb
    // back to the category_templates row a tenant's copy came from, if
    // any. `is_system`/the `tenants()` relation below are the old
    // scheme's leftovers — no longer written by CategoryService, kept
    // here only because the category_tenant table/is_system column still
    // physically exist (scheduled for manual removal separately).
    protected $fillable = [
        'tenant_id',
        'template_id',
        'parent_id',
        'name',
        'name_km',
        'description',
        'image_url',
        'icon',
        'color',
        // food | drink | dessert | alcohol | other
        'type',
        'sort_order',
        'is_active',
        'show_on_pos',
        'show_on_emenu',
        'is_lid_exchange',
        'is_system'
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'show_on_pos' => 'boolean',
        'show_on_emenu' => 'boolean',
        'is_lid_exchange' => 'boolean',
        'is_system'  => 'boolean',
        'sort_order' => 'integer',
    ];

    // Matches the DB column defaults so a freshly-created in-memory
    // instance reflects them immediately, without needing a ->fresh() —
    // Eloquent only sends columns present in $fillable data to the
    // INSERT, so attributes left unset never get back-filled from the
    // DB's own default unless mirrored here too.
    protected $attributes = [
        'show_on_pos' => true,
        'show_on_emenu' => true,
    ];

    // ─── Relationships ────────────────────────────────────────────────────────
    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order');
    }

    public function products()
    {
        return $this->hasMany(Product::class)->orderBy('sort_order');
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function template()
    {
        return $this->belongsTo(CategoryTemplate::class, 'template_id');
    }

    // ─── Old scheme's leftovers — see the class doc-comment above ──────────
    public function tenants()
    {
        return $this->belongsToMany(Tenant::class, 'category_tenant');
    }
}
