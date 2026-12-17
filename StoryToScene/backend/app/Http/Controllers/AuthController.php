<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GoogleIdentityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AuthController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()]);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = strtolower(trim($credentials['email']));

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('Email hoặc mật khẩu không chính xác.'),
            ]);
        }

        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        return response()->json(['user' => $user->fresh()]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
        ]);

        $user = User::create([
            'full_name' => trim($data['full_name']),
            'email' => strtolower(trim($data['email'])),
            'password' => Hash::make($data['password']),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $user], 201);
    }

    public function google(Request $request, GoogleIdentityService $google): JsonResponse
    {
        $request->validate([
            'credential' => ['required', 'string', 'max:8192'],
        ]);

        try {
            $identity = $google->verify($request->string('credential')->toString());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'credential' => $exception->getMessage(),
            ]);
        }

        $user = User::where('google_id', $identity['google_id'])->first();

        if (! $user) {
            $existingEmailUser = User::where('email', $identity['email'])->first();
            if ($existingEmailUser) {
                throw ValidationException::withMessages([
                    'credential' => __('Email này đã tồn tại. Hãy đăng nhập bằng mật khẩu rồi liên kết Google trong phần tài khoản.'),
                ]);
            }
        }

        if (! $user) {
            $user = new User([
                'full_name' => $identity['name'] ?? null,
                'email' => $identity['email'],
                'google_id' => $identity['google_id'],
                'avatar_url' => $identity['picture'],
                'email_verified_at' => now(),
            ]);
        } else {
            $user->avatar_url = $identity['picture'] ?: $user->avatar_url;
            $user->email_verified_at ??= now();
        }

        $user->save();
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        return response()->json(['user' => $user->fresh()]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out']);
    }
}
