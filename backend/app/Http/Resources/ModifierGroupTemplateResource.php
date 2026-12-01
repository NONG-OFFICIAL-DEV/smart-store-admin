<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModifierGroupTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_km' => $this->name_km,
            'selection_type' => $this->selection_type,
            'max_selections' => $this->max_selections,
            'is_required' => $this->is_required,
            'allow_custom_value' => $this->allow_custom_value,
            'custom_suffix' => $this->custom_suffix,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'groups_count' => $this->whenCounted('groups'),
            'business_types' => $this->whenLoaded('businessTypes', fn () => $this->businessTypes->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
            ])),
            'option_templates' => ModifierOptionTemplateResource::collection($this->whenLoaded('optionTemplates')),
        ];
    }
}
