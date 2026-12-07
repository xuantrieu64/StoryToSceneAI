<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Plan\PlanController;
use App\Http\Controllers\Project\ProjectController;
use App\Http\Controllers\VisualStyleController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::get('/csrf', fn () => response()->noContent());
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
        Route::post('/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:auth-verify-email');
        Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:auth-resend-otp');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
        Route::post('/google', [AuthController::class, 'googleLogin'])->middleware('throttle:auth-google');
        Route::post('/2fa/verify', [AuthController::class, 'verifyTwoFactor'])
            ->middleware('throttle:auth-two-factor-verify');
        Route::post('/2fa/resend', [AuthController::class, 'resendTwoFactor'])
            ->middleware('throttle:auth-two-factor-resend');
        Route::post('/2fa/cancel', [AuthController::class, 'cancelTwoFactor'])
            ->middleware('throttle:auth-two-factor-verify');
        Route::post('/2fa/enable/request', [AuthController::class, 'requestEnableTwoFactor'])
            ->middleware(['auth:web', 'session.valid', 'throttle:auth-two-factor-enable']);
        Route::post('/2fa/enable/confirm', [AuthController::class, 'confirmEnableTwoFactor'])
            ->middleware(['auth:web', 'session.valid', 'throttle:auth-two-factor-enable']);
        Route::post('/2fa/disable/request', [AuthController::class, 'requestDisableTwoFactor'])
            ->middleware(['auth:web', 'session.valid', 'throttle:auth-two-factor-disable']);
        Route::post('/2fa/disable/confirm', [AuthController::class, 'confirmDisableTwoFactor'])
            ->middleware(['auth:web', 'session.valid', 'throttle:auth-two-factor-disable']);
        Route::post('/2fa/recovery-codes/regenerate', [AuthController::class, 'regenerateRecoveryCodes'])
            ->middleware(['auth:web', 'session.valid', 'throttle:auth-two-factor-recovery-codes']);
        Route::post('/logout', [AuthController::class, 'logout'])
            ->middleware(['auth:web', 'session.valid', 'throttle:auth-logout']);
    });

    Route::get('/me', [AuthController::class, 'me'])->middleware(['auth:web', 'session.valid', 'throttle:auth-me']);
    Route::get('/plans', [PlanController::class, 'index']);
    Route::prefix('projects')->middleware(['auth:web'])->group(function () {
        Route::get('/', [ProjectController::class, 'index']);

        // Route::get('/', [ProjectController::class, 'index']);
        Route::post('/', [ProjectController::class, 'store']);
        Route::patch('/{project}', [ProjectController::class, 'update']);
        Route::delete('/{project}', [ProjectController::class, 'destroy']);
    });

    Route::post('/visual-styles', [VisualStyleController::class, 'store']);
    Route::get('/visual-styles', [VisualStyleController::class, 'index']);
    Route::patch('/visual-styles/{visualStyle}', [VisualStyleController::class, 'update']);
    Route::delete('/visual-styles/{visualStyle}', [VisualStyleController::class, 'destroy']);
});

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'db' => DB::connection()->getPdo() ? 'connected' : 'failed',
        'redis' => Cache::store('redis')->put('health', 1, 10) ? 'connected' : 'failed',
    ]);
});
