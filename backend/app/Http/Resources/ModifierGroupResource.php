<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModifierGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'template_id' => $this->template_id,
            'template' => $this->whenLoaded('template', fn () => $this->template ? [
                'id' => $this->template->id,
                'name' => $this->template->name,
            ] : null),
            'name' => $this->name,
            'name_km' => $this->name_km,
            'selection_type' => $this->selection_type,
            'min_selections' => $this->min_selections,
            'max_selections' => $this->max_selections,
            'is_required' => $this->is_required,
            'allow_custom_value' => $this->allow_custom_value,
            'custom_suffix' => $this->custom_suffix,
            'products_count' => $this->whenCounted('products'),
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'price_adjustment' => $o->price_adjustment,
                'is_available' => $o->is_available,
                'is_default' => $o->is_default,
                'sort_order' => $o->sort_order,
            ])),
        ];
    }
}
