<?php

namespace App\Http\Requests;

use App\Traits\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdatePurchaseOrderRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'uuid'],
            'supplier_id' => ['required', 'uuid', 'exists:suppliers,id'],
            'expected_delivery' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'created_by_staff_id' => ['nullable', 'uuid', 'exists:staff,id'],
            // partially_received/received are only ever reached through
            // receive() itself — never assignable directly here.
            'status' => ['sometimes', Rule::in(['submitted', 'confirmed', 'cancelled'])],

            'items' => ['sometimes', 'array', 'min:1'],
            'items.*' => Rule::forEach(function ($value) {
                $isIngredient = ($value['target_type'] ?? null) === 'ingredient';

                return [
                    'target_type' => ['required', Rule::in(['ingredient', 'product'])],
                    'ingredient_id' => [$isIngredient ? 'required' : 'prohibited', 'uuid', 'exists:ingredients,id'],
                    'product_id' => [! $isIngredient ? 'required' : 'prohibited', 'uuid', 'exists:products,id'],
                    'product_unit_id' => [$isIngredient ? 'prohibited' : 'nullable', 'uuid', 'exists:product_units,id'],
                    'quantity_ordered' => ['required', 'numeric', 'min:0.001'],
                    'unit_cost' => ['required', 'numeric', 'min:0'],
                ];
            }),
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->error('Validation failed.', 422, $validator->errors()->toArray(), 'VALIDATION_FAILED'));
    }
}
