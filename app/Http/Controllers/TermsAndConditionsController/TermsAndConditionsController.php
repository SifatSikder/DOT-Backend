<?php

namespace App\Http\Controllers\TermsAndConditionsController;

use App\Http\Controllers\Controller;
use App\Repositories\TermsAndConditions\TermsAndConditionsRepository;
use Illuminate\Http\Request;

class TermsAndConditionsController extends Controller
{
    public function setTermsAndConditions(Request $request)
    {
        $result = TermsAndConditionsRepository::setTermsAndConditions($request);
        return response()->json($result, $result['status']);
    }

    public function getTermsAndConditions()
    {
        $result = TermsAndConditionsRepository::getTermsAndConditions();
        return response()->json($result, $result['status']);
    }
}