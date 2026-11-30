<?php

namespace App\Models;

class PurchaseOrderItem extends BaseModel
{
    public $timestamps = false;

    protected $fillable = [
        'purchase_order_id',
        'target_type',
        'ingredient_id',
        'product_id',
        'product_unit_id',
        'item_name',
        'unit_name',
        'qty_per_base',
        'quantity_ordered',
        'quantity_received',
        'unit_cost',
        'total_cost',
        'received_at',
    ];

    protected $casts = [
        'quantity_ordered'  => 'decimal:3',
        'quantity_received' => 'decimal:3',
        'qty_per_base'      => 'decimal:3',
        'unit_cost'         => 'decimal:4',
        'total_cost'        => 'decimal:2',
        'received_at'       => 'datetime',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productUnit()
    {
        return $this->belongsTo(ProductUnit::class);
    }

    public function isIngredient(): bool
    {
        return $this->target_type === 'ingredient';
    }

    public function isProduct(): bool
    {
        return $this->target_type === 'product';
    }
}
