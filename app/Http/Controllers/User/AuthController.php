<?php

namespace App\Http\Controllers\User;

use App\Repositories\User\AuthRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class AuthController extends BaseController
{
    public function Register(Request $request)
    {
        return response()->json(AuthRepository::register($request));
    }

    public function Login(Request $request): JsonResponse
    {
        return response()->json(AuthRepository::login($request));
    }

    public function Logout()
    {
        return response()->json(AuthRepository::logout());
    }

    public function ForgotPassword(Request $request)
    {
        return response()->json(AuthRepository::forgotPassword($request));
    }

    public function ResetPassword(Request $request)
    {
        return response()->json(AuthRepository::resetPassword($request));
    }

    public function Refresh()
    {
        return response()->json(AuthRepository::refresh());
    }

    public function GoogleAuth(Request $request)
    {
        return response()->json(AuthRepository::googleAuth($request));
    }
}
