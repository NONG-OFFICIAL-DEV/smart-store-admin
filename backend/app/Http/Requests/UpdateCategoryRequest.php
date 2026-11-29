<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Traits\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateCategoryRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'uuid', 'exists:categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:7'],
            'type' => ['nullable', 'string', 'in:food,drink,dessert,alcohol,other'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
            'show_on_pos' => ['boolean'],
            'show_on_emenu' => ['boolean'],
            'is_lid_exchange' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $name = trim((string) $this->input('name'));
            if ($name === '') {
                return;
            }

            $categoryId = $this->route('category')?->id ?? $this->route('category');

            // TenantScope already restricts this to the caller's own
            // categories — no need to resolve/filter by tenant_id here.
            $exists = Category::whereRaw('lower(name) = ?', [mb_strtolower($name)])
                ->where('id', '!=', $categoryId)
                ->exists();

            if ($exists) {
                $validator->errors()->add('name', 'A category with this name already exists.');
            }
        });
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->error('Validation failed.', 422, $validator->errors()->toArray(), 'VALIDATION_FAILED'));
    }
}
