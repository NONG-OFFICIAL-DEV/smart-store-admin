<?php

namespace App\Models;

/**
 * One "choice" a modifier group template starts with. price_adjustment
 * here is only a STARTING price — once copied into a real ModifierOption,
 * the tenant owns that row and can change its price freely, independently
 * of this template and of every other tenant who copied it.
 */
class ModifierOptionTemplate extends BaseModel
{
    public $timestamps = false;

    protected $fillable = [
        'modifier_group_template_id',
        'name',
        'price_adjustment',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'price_adjustment' => 'decimal:2',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function groupTemplate()
    {
        return $this->belongsTo(ModifierGroupTemplate::class, 'modifier_group_template_id');
    }
}
