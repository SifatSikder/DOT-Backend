<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\CookieConsent;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class CookieConsentController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'consent_status' => 'required|in:accepted,declined',
                'consent_categories' => 'array',
                'session_id' => 'string|nullable',
            ]);

            $userId = Auth::id();
            $sessionId = $request->input('session_id', session()->getId());

            $this->deactivateExistingConsents($userId, $sessionId);

            $consent = CookieConsent::create([
                'user_id' => $userId,
                'session_id' => $sessionId,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'consent_status' => $request->input('consent_status'),
                'consent_categories' => $request->input('consent_categories', []),
                'consent_date' => Carbon::now(),
                'expires_at' => Carbon::now()->addDays(365),
                'is_active' => true,
                'consent_version' => '1.0',
            ]);

            return response()->json([ 'status' => 200, 'message' => 'Cookie consent recorded successfully', 'data' => ['consent_id' => $consent->_id, 'consent_status' => $consent->consent_status, 'expires_at' => $consent->expires_at]],200);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'message' => 'Failed to record cookie consent', 'error' => $e->getMessage()], 200);
        }
    }

    public function status(Request $request): JsonResponse
    {
        try {
            $userId = Auth::id();
            $sessionId = $request->input('session_id', session()->getId());
            $consent = $this->findActiveConsent($userId, $sessionId);

            if (!$consent) return response()->json(['status' => 'success', 'data' => ['has_consent' => false, 'consent_required' => true]]);

            return response()->json(['status' => 200, 'data' => ['has_consent' => true, 'consent_required' => false, 'consent_status' => $consent->consent_status, 'consent_categories' => $consent->consent_categories, 'consent_date' => $consent->consent_date, 'expires_at' => $consent->expires_at]],200);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'message' => 'Failed to get consent status', 'error' => $e->getMessage()], 200);
        }
    }

    public function withdraw(Request $request): JsonResponse
    {
        try {
            $userId = Auth::id();
            $sessionId = $request->input('session_id', session()->getId());
            $consent = $this->findActiveConsent($userId, $sessionId);

            if (!$consent) return response()->json(['status' => 'error', 'message' => 'No active consent found'], 404);
            $consent->withdraw();

            return response()->json(['status' => 200, 'message' => 'Cookie consent withdrawn successfully'],200);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'message' => 'Failed to withdraw consent', 'error' => $e->getMessage()], 200);
        }
    }

    private function deactivateExistingConsents(?string $userId, string $sessionId): void
    {
        if ($userId) CookieConsent::where('user_id', $userId)->where('is_active', true)->update(['is_active' => false]);
        else CookieConsent::where('session_id', $sessionId)->where('is_active', true)->update(['is_active' => false]);
    }

    private function findActiveConsent(?string $userId, string $sessionId): ?CookieConsent
    {
        if ($userId) {
            $consent = CookieConsent::where('user_id', $userId)->active()->latest('consent_date')->first();
            if ($consent) return $consent;
        }
        return CookieConsent::where('session_id', $sessionId)->active()->latest('consent_date')->first();
    }
}
