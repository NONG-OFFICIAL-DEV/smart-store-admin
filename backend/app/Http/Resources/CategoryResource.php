<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'template_id' => $this->template_id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'name_km' => $this->name_km,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'icon' => $this->icon,
            'color' => $this->color,
            'type' => $this->type,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'show_on_pos' => $this->show_on_pos,
            'show_on_emenu' => $this->show_on_emenu,
            'is_lid_exchange' => $this->is_lid_exchange,
            'products_count' => $this->whenCounted('products'),
            'template' => $this->whenLoaded('template', fn () => $this->template ? [
                'id' => $this->template->id,
                'name' => $this->template->name,
            ] : null),
        ];
    }
}
