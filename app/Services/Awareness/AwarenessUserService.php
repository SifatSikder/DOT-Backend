<?php

namespace App\Services\Awareness;

use App\Models\CustomPackage;
use App\Models\PackagePurchase;
use App\Models\AwarenessEnrollment;
use Illuminate\Support\Facades\Auth;

class AwarenessUserService
{

    public static function getUserPackageLevel(): int
    {
        $user = Auth::user();
        $userPackage = PackagePurchase::where('user_id', $user->_id)->where('status', 'active')->first();
        if (!$userPackage) throw new \Exception('No active package found for user');
        $pricingPackage = CustomPackage::where('_id', $userPackage->pricing_package_id)->first();
        if (!$pricingPackage) throw new \Exception('Pricing package not found');
        return $pricingPackage->package_level;
    }
    
    public static function findUserEnrollment(string $awarenessId, ?string $userId = null): ?AwarenessEnrollment
    {
        $userId ??= Auth::user()->_id;
        return AwarenessEnrollment::where('user_id', $userId)->get()
            ->first(function($enrollment) use ($awarenessId) {
                return isset($enrollment->course_data['id']) && $enrollment->course_data['id'] == $awarenessId;
            });
    }

    public static function findCompletionPercentage(string $awarenessId): int
    {
        $enrollment = self::findUserEnrollment($awarenessId);
        if($enrollment === null) return 0;
        return $enrollment->course_data['completion_percentage'];
    }
}