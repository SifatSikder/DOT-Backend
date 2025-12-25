<?php

namespace App\Repositories\TermsAndConditions;

use App\Models\TermsAndConditionModels\TermsAndConditions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TermsAndConditionsRepository
{
    public static function setTermsAndConditions(Request $request): array
    {
        try {
            $input = $request->input();
            $validator = Validator::make($input, ['termsAndConditions' => 'required|string']);
            if ($validator->fails()) return ['status' => 500, 'error' => $validator->errors()];
            
            $termsAndConditions = TermsAndConditions::first();
            if ($termsAndConditions) $termsAndConditions->update(['termsAndConditions' => $input['termsAndConditions']]);
            else TermsAndConditions::create(['termsAndConditions' => $input['termsAndConditions']]);
            
            return ['status' => 200, 'message' => 'Terms and conditions updated successfully'];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function getTermsAndConditions(): array
    {
        try {
            $termsAndConditions = TermsAndConditions::first();
            $termsAndConditions = $termsAndConditions ? $termsAndConditions->termsAndConditions : '';
            return ['status' => 200, 'data' => $termsAndConditions];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }
}
