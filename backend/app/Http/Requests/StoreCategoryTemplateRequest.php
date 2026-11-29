<?php

namespace App\Http\Requests;

use App\Traits\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreCategoryTemplateRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        // Route-level 'superadmin' middleware is the real gate — see
        // routes/api.php. Matches StoreCategoryRequest's own convention.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', 'in:food,drink,dessert,alcohol,other'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
            'business_type_ids' => ['nullable', 'array'],
            'business_type_ids.*' => ['uuid', 'exists:business_types,id'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->error('Validation failed.', 422, $validator->errors()->toArray(), 'VALIDATION_FAILED'));
    }
}
