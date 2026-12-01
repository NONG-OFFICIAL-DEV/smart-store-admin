<?php

namespace App\Http\Requests;

use App\Traits\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreModifierGroupTemplateRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        // Route-level 'superadmin' middleware is the real gate — see
        // routes/api.php. Matches StoreCategoryTemplateRequest's own convention.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'selection_type' => ['required', 'in:single,multiple'],
            'max_selections' => ['nullable', 'integer', 'min:2', 'max:10'],
            'is_required' => ['boolean'],
            'allow_custom_value' => ['boolean'],
            'custom_suffix' => ['nullable', 'string', 'max:10'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
            'business_type_ids' => ['nullable', 'array'],
            'business_type_ids.*' => ['uuid', 'exists:business_types,id'],

            // No options.*.is_available — not meaningful on a template,
            // every copied option starts available.
            'options' => ['required', 'array', 'min:1'],
            'options.*.id' => ['nullable', 'uuid'],
            'options.*.name' => ['required', 'string', 'max:100'],
            'options.*.price_adjustment' => ['nullable', 'numeric'],
            'options.*.is_default' => ['boolean'],
            'options.*.sort_order' => ['nullable', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $options = collect($this->input('options', []));

            $names = $options->pluck('name')->filter()->map(fn ($n) => mb_strtolower(trim($n)));
            if ($names->count() !== $names->unique()->count()) {
                $validator->errors()->add('options', 'Choice names must be unique within the group.');
            }

            if ($this->input('selection_type') === 'single') {
                $defaults = $options->filter(fn ($o) => !empty($o['is_default']))->count();
                if ($defaults > 1) {
                    $validator->errors()->add('options', 'Only one choice can be the default for "Pick one".');
                }
            }

            if ($this->input('selection_type') === 'multiple') {
                $max = (int) $this->input('max_selections', 0);
                if ($max > 0 && $max > $options->count()) {
                    $validator->errors()->add('max_selections', 'Max can\'t be more than the number of choices.');
                }
            }
        });
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->error('Validation failed.', 422, $validator->errors()->toArray(), 'VALIDATION_FAILED'));
    }
}
