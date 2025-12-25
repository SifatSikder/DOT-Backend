<?php

namespace App\Services\Admin\AwarenessManagement;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AwarenessValidator
{
    protected $rules = [
        'title' => 'required|string',
        'slug' => 'nullable|string',
        'description' => 'nullable|string',
        'banner' => 'nullable|string',
        'selected_package' => 'required|array',
        'issue_certificate' => 'required|boolean',
        'featured' => 'required|boolean',
        'publish' => 'required|boolean',
        'course_cost' => 'nullable|numeric|min:0',
        'currency' => 'nullable|string|in:USD,GBP,BDT',
        'course_cost_bkash' => 'nullable|numeric|min:0',
        'currency_bkash' => 'nullable|string|in:USD,GBP,BDT',
        'discount_codes' => 'nullable|array',
        'discount_codes.*.code' => 'nullable|string|max:50',
        'discount_codes.*.percentage' => 'nullable|numeric|min:0|max:100',
        'lock_type' => 'nullable|string|in:none,course,certificate',
    ];

    protected $updateRules = [
        'title' => 'sometimes|required|string',
        'slug' => 'sometimes|nullable|string',
        'description' => 'sometimes|nullable|string',
        'banner' => 'sometimes|nullable|string',
        'selected_package' => 'sometimes|required|array',
        'issue_certificate' => 'sometimes|required|boolean',
        'featured' => 'required|boolean',
        'publish' => 'required|boolean',
        'course_cost' => 'sometimes|nullable|numeric|min:0',
        'currency' => 'sometimes|nullable|string|in:USD,GBP,BDT',
        'course_cost_bkash' => 'sometimes|nullable|numeric|min:0',
        'currency_bkash' => 'sometimes|nullable|string|in:USD,GBP,BDT',
        'discount_codes' => 'sometimes|nullable|array',
        'discount_codes.*.code' => 'sometimes|nullable|string|max:50',
        'discount_codes.*.percentage' => 'sometimes|nullable|numeric|min:0|max:100',
        'lock_type' => 'sometimes|nullable|string|in:none,course,certificate',
    ];

    public function validate(Request $request, bool $isCreate = true): array
    {
        $rules = $isCreate ? $this->rules : $this->updateRules;
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $allowedKeys = array_filter(array_keys($rules), fn($key) => !str_contains($key, '.*.'));
        return $request->only($allowedKeys);
    }
}