<?php

use App\Http\Controllers\Api\Admin\AdminAiManagementController;
use App\Http\Controllers\Api\Admin\AdminPlanController;
use App\Http\Controllers\Api\Admin\AdminStorytellingStyleController;
use App\Http\Controllers\Api\Admin\AdminSubscriptionController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AdminVisualStyleController;
use App\Http\Controllers\Api\Admin\AdminVoiceController;
use App\Http\Controllers\Api\Admin\AdminWebhookLogController;
use App\Http\Controllers\Api\Admin\BlogPostController;
use App\Http\Controllers\Api\Admin\BlogTaxonomyController;
use App\Http\Controllers\Api\Admin\BlogUploadController;
use App\Http\Controllers\Api\AuthController as AdminAuthController;
use App\Http\Controllers\Api\Blog\PublicBlogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Billing\CreditPurchaseController;
use App\Http\Controllers\Plan\PlanController;
use App\Http\Controllers\Project\AiJobController;
use App\Http\Controllers\Project\CharacterController;
use App\Http\Controllers\Project\FinalVideoController;
use App\Http\Controllers\Project\FrameController;
use App\Http\Controllers\Project\ProjectController;
use App\Http\Controllers\Project\ScriptAssistantController;
use App\Http\Controllers\Project\ScriptController;
use App\Http\Controllers\Project\StoryboardController;
use App\Http\Controllers\Project\StoryController;
use App\Http\Controllers\Project\VideoController;
use App\Http\Controllers\Project\VoiceController;
use App\Http\Controllers\StorytellingStyleController;
use App\Http\Controllers\Subscription\SubscriptionController;
use App\Http\Controllers\VisualStyleController;
use App\Http\Controllers\Webhook\VietQrWebhookController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
        Route::post('/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:auth-verify-email');
        Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:auth-resend-otp');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
        Route::post('/google', [AuthController::class, 'googleLogin'])->middleware('throttle:auth-google');

        // 2FA challenge (chỉ cho token challenge truy cập 3 route verify/resend/cancel + logout)
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/2fa/verify', [AuthController::class, 'verifyTwoFactor'])
                ->middleware('throttle:auth-two-factor-verify');
            Route::post('/2fa/resend', [AuthController::class, 'resendTwoFactor'])
                ->middleware('throttle:auth-two-factor-resend');
            Route::post('/2fa/cancel', [AuthController::class, 'cancelTwoFactor'])
                ->middleware('throttle:auth-two-factor-verify');
            Route::post('/logout', [AuthController::class, 'logout'])
                ->middleware('throttle:auth-logout');
        });

        // Các route quản lý 2FA & heartbeat bắt buộc phiên đăng nhập đầy đủ (chặn challenge token)
        Route::middleware(['auth:sanctum', 'full_session'])->group(function () {
            Route::post('/2fa/enable/request', [AuthController::class, 'requestEnableTwoFactor'])
                ->middleware('throttle:auth-two-factor-enable');
            Route::post('/2fa/enable/confirm', [AuthController::class, 'confirmEnableTwoFactor'])
                ->middleware('throttle:auth-two-factor-enable');
            Route::post('/2fa/disable/request', [AuthController::class, 'requestDisableTwoFactor'])
                ->middleware('throttle:auth-two-factor-disable');
            Route::post('/2fa/disable/confirm', [AuthController::class, 'confirmDisableTwoFactor'])
                ->middleware('throttle:auth-two-factor-disable');
            Route::post('/2fa/recovery-codes/regenerate', [AuthController::class, 'regenerateRecoveryCodes'])
                ->middleware('throttle:auth-two-factor-recovery-codes');

            Route::post('/heartbeat', [AuthController::class, 'heartbeat'])
                ->middleware('throttle:60,1');
        });
    });

    Route::get('/me', [AuthController::class, 'me'])
        ->middleware(['auth:sanctum', 'full_session', 'throttle:auth-me']);

    Route::get('/plans', [PlanController::class, 'index']);
    Route::get('/credit-packages', [CreditPurchaseController::class, 'packages']);

    Route::prefix('credits')->middleware(['auth:sanctum', 'full_session'])->group(function () {
        Route::get('/orders', [CreditPurchaseController::class, 'index'])
            ->middleware('throttle:subscription-poll');
        Route::post('/orders', [CreditPurchaseController::class, 'store'])
            ->middleware('throttle:subscription-orders');
        Route::get('/orders/{order}', [CreditPurchaseController::class, 'show'])
            ->whereNumber('order')
            ->middleware('throttle:subscription-poll');
        Route::post('/orders/{order}/cancel', [CreditPurchaseController::class, 'cancel'])
            ->whereNumber('order')
            ->middleware('throttle:subscription-orders');
    });

    Route::prefix('subscriptions')->middleware(['auth:sanctum', 'full_session'])->group(function () {
        Route::get('/orders', [SubscriptionController::class, 'index'])
            ->middleware('throttle:subscription-poll');
        Route::post('/orders', [SubscriptionController::class, 'store'])
            ->middleware('throttle:subscription-orders');
        Route::get('/orders/{order}', [SubscriptionController::class, 'show'])
            ->whereNumber('order')
            ->middleware('throttle:subscription-poll');
        Route::post('/orders/{order}/cancel', [SubscriptionController::class, 'cancel'])
            ->whereNumber('order')
            ->middleware('throttle:subscription-orders');
    });

    Route::post('/webhooks/vietqr', [VietQrWebhookController::class, 'handle'])
        ->middleware('throttle:vietqr-webhook');

    Route::prefix('projects')->middleware(['auth:sanctum', 'full_session'])->group(function () {
        Route::get('/', [ProjectController::class, 'index']);
        Route::post('/', [ProjectController::class, 'store']);
        Route::get('/{project}', [ProjectController::class, 'show']);
        Route::patch('/{project}', [ProjectController::class, 'update']);
        Route::delete('/{project}', [ProjectController::class, 'destroy']);
        Route::post('/{project}/context/suggest', [ProjectController::class, 'suggestContext']);

        Route::get('/{project}/story', [StoryController::class, 'show']);
        Route::put('/{project}/story/source', [StoryController::class, 'saveSource']);
        Route::post('/{project}/story/generate-from-idea', [StoryController::class, 'generateFromIdea']);
        Route::post('/{project}/story/import', [StoryController::class, 'import']);
        Route::post('/{project}/story/analyze', [StoryController::class, 'analyze']);
        Route::patch('/{project}/chapters/{chapter}', [StoryController::class, 'updateChapter']);
        Route::delete('/{project}/chapters/{chapter}', [StoryController::class, 'destroyChapter']);
        Route::post('/{project}/chapters/bulk-delete', [StoryController::class, 'bulkDestroyChapters']);
        Route::get('/{project}/chapters/{chapter}/events', [StoryController::class, 'chapterEvents']);

        Route::get('/{project}/script-assistant', [ScriptAssistantController::class, 'show']);
        Route::post('/{project}/script-assistant/messages', [ScriptAssistantController::class, 'sendMessage']);
        Route::put('/{project}/script-assistant/outline', [ScriptAssistantController::class, 'updateOutline']);
        Route::put('/{project}/script-assistant/strategy', [ScriptAssistantController::class, 'updateStrategy']);
        Route::put('/{project}/script-assistant/episodes/{episode}', [ScriptAssistantController::class, 'updateEpisodeScript']);
        Route::delete('/{project}/script-assistant/episodes/{episode}', [ScriptAssistantController::class, 'destroyEpisode']);
        Route::post('/{project}/script-assistant/memory', [ScriptAssistantController::class, 'memoryAction']);

        Route::get('/{project}/scripts', [ScriptController::class, 'index']);
        Route::post('/{project}/scripts', [ScriptController::class, 'store']);
        Route::get('/{project}/scripts/{episode}', [ScriptController::class, 'show']);
        Route::match(['put', 'patch'], '/{project}/scripts/{episode}', [ScriptController::class, 'update']);
        Route::post('/{project}/scripts/bulk', [ScriptController::class, 'bulkStore']);
        Route::post('/{project}/scripts/bulk-delete', [ScriptController::class, 'bulkDestroy']);
        Route::delete('/{project}/scripts/{episode}', [ScriptController::class, 'destroy']);

        Route::get('/{project}/characters', [CharacterController::class, 'index']);
        Route::post('/{project}/characters', [CharacterController::class, 'store']);
        Route::get('/{project}/characters/{asset}', [CharacterController::class, 'show']);
        Route::patch('/{project}/characters/{asset}', [CharacterController::class, 'update']);
        Route::delete('/{project}/characters/{asset}', [CharacterController::class, 'destroy']);
        Route::post('/{project}/characters/{asset}/generate-image', [CharacterController::class, 'generateImage']);
        Route::post('/{project}/characters/{asset}/approve', [CharacterController::class, 'approveImage']);

        Route::get('/{project}/storyboards', [StoryboardController::class, 'workspace']);
        Route::get('/{project}/episodes/{episode}/storyboard', [StoryboardController::class, 'show']);
        Route::post('/{project}/episodes/{episode}/storyboard/generate', [StoryboardController::class, 'generate']);
        Route::patch('/{project}/episodes/{episode}/storyboard/shots/{shotNumber}', [StoryboardController::class, 'updateShot']);
        Route::post('/{project}/episodes/{episode}/storyboard/chat', [StoryboardController::class, 'chat']);

        Route::post('/{project}/episodes/{episode}/frames/generate', [FrameController::class, 'generate']);
        Route::post('/{project}/episodes/{episode}/shots/{shotNumber}/frames/select', [FrameController::class, 'selectVariant']);

        Route::get('/{project}/voice/workspace', [VoiceController::class, 'workspace']);
        Route::put('/{project}/voice/settings', [VoiceController::class, 'updateSetting']);
        Route::post('/{project}/episodes/{episode}/voice/generate', [VoiceController::class, 'generate']);

        Route::post('/{project}/episodes/{episode}/video/generate', [VideoController::class, 'generate']);
        Route::post('/{project}/episodes/{episode}/shots/{shotNumber}/video/select', [VideoController::class, 'selectVariant']);
        Route::get('/{project}/episodes/{episode}/video/exports', [FinalVideoController::class, 'index']);
        Route::post('/{project}/episodes/{episode}/video/export', [FinalVideoController::class, 'store']);
        Route::get('/{project}/episodes/{episode}/video/exports/{render}', [FinalVideoController::class, 'show']);

        Route::get('/{project}/ai-jobs/{aiJob}', [AiJobController::class, 'show'])->whereUuid('aiJob');
    });

    Route::middleware(['auth:sanctum', 'full_session'])->group(function () {
        Route::get('/video-models', [VideoController::class, 'models']);
        Route::get('/visual-styles', [VisualStyleController::class, 'index']);
        Route::get('/storytelling-styles', [StorytellingStyleController::class, 'index']);
    });
});

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'db' => DB::connection()->getPdo() ? 'connected' : 'failed',
        'redis' => Cache::store('redis')->put('health', 1, 10) ? 'connected' : 'failed',
    ]);
});

/* ------------------- Xác thực khu quản trị (Sanctum) ---------------------- */
/* Tách riêng khỏi đăng nhập người dùng JWT ở /api/v1/auth. */

Route::prefix('auth')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:20,1');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/2fa/verify', [AdminAuthController::class, 'verifyTwoFactor'])->middleware('throttle:auth-two-factor-verify');
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
    Route::middleware(['auth:sanctum', 'full_session', 'admin'])->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/heartbeat', [AdminAuthController::class, 'heartbeat'])->middleware('throttle:60,1');
    });
});

/* --------------------------- Blog – công khai ----------------------------- */

Route::prefix('blog')->middleware('throttle:120,1')->group(function () {
    Route::get('/posts', [PublicBlogController::class, 'index']);
    Route::get('/posts/{slug}', [PublicBlogController::class, 'show'])->where('slug', '[a-z0-9-]+');
    Route::get('/categories', [PublicBlogController::class, 'categories']);
    Route::get('/tags', [PublicBlogController::class, 'tags']);
});

/* --------------------------- Blog – quản trị ------------------------------ */

Route::prefix('admin/blog')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.blog.')
    ->group(function () {
        Route::post('/posts/preview', [BlogPostController::class, 'preview'])->name('posts.preview');
        Route::apiResource('posts', BlogPostController::class);

        Route::get('/categories', [BlogTaxonomyController::class, 'categories'])->name('categories.index');
        Route::post('/categories', [BlogTaxonomyController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [BlogTaxonomyController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [BlogTaxonomyController::class, 'destroyCategory'])->name('categories.destroy');

        Route::get('/tags', [BlogTaxonomyController::class, 'tags'])->name('tags.index');
        Route::post('/tags', [BlogTaxonomyController::class, 'storeTag'])->name('tags.store');
        Route::put('/tags/{tag}', [BlogTaxonomyController::class, 'updateTag'])->name('tags.update');
        Route::delete('/tags/{tag}', [BlogTaxonomyController::class, 'destroyTag'])->name('tags.destroy');

        Route::post('/uploads', [BlogUploadController::class, 'store'])->middleware('throttle:30,1')->name('uploads.store');
    });

/* ------------------------- Người dùng – quản trị ---------------------------- */

Route::prefix('admin/users')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.users.')
    ->group(function () {
        Route::get('/stats', [AdminUserController::class, 'stats'])->name('stats');
        Route::post('/bulk-action', [AdminUserController::class, 'bulkAction'])->name('bulk');

        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::post('/', [AdminUserController::class, 'store'])->name('store');
        Route::get('/{user}', [AdminUserController::class, 'show'])->withTrashed()->whereNumber('user')->name('show');
        Route::put('/{user}', [AdminUserController::class, 'update'])->withTrashed()->whereNumber('user')->name('update');
        Route::patch('/{user}/status', [AdminUserController::class, 'updateStatus'])->whereNumber('user')->name('status');
        Route::delete('/{user}', [AdminUserController::class, 'destroy'])->withTrashed()->whereNumber('user')->name('destroy');
        Route::post('/{user}/restore', [AdminUserController::class, 'restore'])->withTrashed()->whereNumber('user')->name('restore');
        Route::post('/{user}/revoke-sessions', [AdminUserController::class, 'revokeSessions'])->whereNumber('user')->name('revoke-sessions');
        Route::post('/{user}/disable-2fa', [AdminUserController::class, 'disableTwoFactor'])->whereNumber('user')->name('disable-2fa');
        Route::post('/{user}/credits', [AdminUserController::class, 'adjustCredits'])->whereNumber('user')->name('credits');
    });

/* ------------------------- Giọng nói – quản trị --------------------------- */

Route::prefix('admin/visual-styles')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.visual-styles.')
    ->group(function () {
        Route::get('/stats', [AdminVisualStyleController::class, 'stats'])->name('stats');
        Route::post('/reorder', [AdminVisualStyleController::class, 'reorder'])->name('reorder');
        Route::get('/', [AdminVisualStyleController::class, 'index'])->name('index');
        Route::post('/', [AdminVisualStyleController::class, 'store'])->name('store');
        Route::get('/{visualStyle}', [AdminVisualStyleController::class, 'show'])->whereNumber('visualStyle')->name('show');
        Route::put('/{visualStyle}', [AdminVisualStyleController::class, 'update'])->whereNumber('visualStyle')->name('update');
        Route::patch('/{visualStyle}/toggle', [AdminVisualStyleController::class, 'toggle'])->whereNumber('visualStyle')->name('toggle');
        Route::delete('/{visualStyle}', [AdminVisualStyleController::class, 'destroy'])->whereNumber('visualStyle')->name('destroy');
    });

Route::prefix('admin/storytelling-styles')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.storytelling-styles.')
    ->group(function () {
        Route::get('/stats', [AdminStorytellingStyleController::class, 'stats'])->name('stats');
        Route::post('/reorder', [AdminStorytellingStyleController::class, 'reorder'])->name('reorder');
        Route::get('/', [AdminStorytellingStyleController::class, 'index'])->name('index');
        Route::post('/', [AdminStorytellingStyleController::class, 'store'])->name('store');
        Route::get('/{storytellingStyle}', [AdminStorytellingStyleController::class, 'show'])->whereNumber('storytellingStyle')->name('show');
        Route::put('/{storytellingStyle}', [AdminStorytellingStyleController::class, 'update'])->whereNumber('storytellingStyle')->name('update');
        Route::patch('/{storytellingStyle}/toggle', [AdminStorytellingStyleController::class, 'toggle'])->whereNumber('storytellingStyle')->name('toggle');
        Route::delete('/{storytellingStyle}', [AdminStorytellingStyleController::class, 'destroy'])->whereNumber('storytellingStyle')->name('destroy');
    });

Route::prefix('admin/voices')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.voices.')
    ->group(function () {
        Route::get('/stats', [AdminVoiceController::class, 'stats'])->name('stats');
        Route::post('/reorder', [AdminVoiceController::class, 'reorder'])->name('reorder');
        Route::post('/bulk-action', [AdminVoiceController::class, 'bulkAction'])->name('bulk');
        Route::post('/upload-preview', [AdminVoiceController::class, 'uploadPreview'])
            ->middleware('throttle:30,1')
            ->name('upload-preview');
        Route::post('/sync-resona', [AdminVoiceController::class, 'syncResona'])
            ->middleware('throttle:10,1')
            ->name('sync-resona');

        Route::get('/', [AdminVoiceController::class, 'index'])->name('index');
        Route::post('/', [AdminVoiceController::class, 'store'])->name('store');
        Route::get('/{voice}', [AdminVoiceController::class, 'show'])->whereNumber('voice')->name('show');
        Route::put('/{voice}', [AdminVoiceController::class, 'update'])->whereNumber('voice')->name('update');
        Route::patch('/{voice}/toggle', [AdminVoiceController::class, 'toggle'])->whereNumber('voice')->name('toggle');
        Route::delete('/{voice}', [AdminVoiceController::class, 'destroy'])->whereNumber('voice')->name('destroy');
    });

/* ---------------------- Gói cước – quản trị ------------------------------- */

Route::prefix('admin/plans')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.plans.')
    ->group(function () {
        Route::get('/', [AdminPlanController::class, 'index'])->name('index');
        Route::post('/', [AdminPlanController::class, 'store'])->name('store');
        Route::get('/{plan}', [AdminPlanController::class, 'show'])->whereNumber('plan')->name('show');
        Route::put('/{plan}', [AdminPlanController::class, 'update'])->whereNumber('plan')->name('update');
        Route::patch('/{plan}/toggle', [AdminPlanController::class, 'toggle'])->whereNumber('plan')->name('toggle');
        Route::delete('/{plan}', [AdminPlanController::class, 'destroy'])->whereNumber('plan')->name('destroy');
    });

/* ---------------------- Đơn hàng & Webhook – quản trị --------------------- */

Route::prefix('admin/subscriptions')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.subscriptions.')
    ->group(function () {
        Route::get('/stats', [AdminSubscriptionController::class, 'stats'])->name('stats');
        Route::get('/', [AdminSubscriptionController::class, 'index'])->name('index');
        Route::get('/{subscription}', [AdminSubscriptionController::class, 'show'])->whereNumber('subscription')->name('show');
        Route::post('/{subscription}/manual-activate', [AdminSubscriptionController::class, 'manualActivate'])->whereNumber('subscription')->name('manual-activate');
        Route::post('/{subscription}/refund', [AdminSubscriptionController::class, 'refund'])->whereNumber('subscription')->name('refund');
    });

Route::get('/admin/webhook-logs', [AdminWebhookLogController::class, 'index'])
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.webhook-logs.index');

/* -------------------- Hệ thống AI, Credit & Hạn mức – quản trị ------------ */

Route::prefix('admin/ai')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.ai.')
    ->group(function () {
        Route::get('/settings', [AdminAiManagementController::class, 'settings'])->name('settings');
        Route::put('/settings', [AdminAiManagementController::class, 'updateSettings'])->name('settings.update');

        Route::get('/providers', [AdminAiManagementController::class, 'providers'])->name('providers.index');
        Route::put('/providers/{provider}', [AdminAiManagementController::class, 'updateProvider'])->whereNumber('provider')->name('providers.update');
        Route::patch('/providers/{provider}/toggle', [AdminAiManagementController::class, 'toggleProvider'])->whereNumber('provider')->name('providers.toggle');
        Route::post('/providers/{provider}/reset-budget', [AdminAiManagementController::class, 'resetProviderBudget'])->whereNumber('provider')->name('providers.reset-budget');

        Route::get('/models', [AdminAiManagementController::class, 'models'])->name('models.index');
        Route::post('/models', [AdminAiManagementController::class, 'storeModel'])->name('models.store');
        Route::put('/models/{model}', [AdminAiManagementController::class, 'updateModel'])->whereNumber('model')->name('models.update');
        Route::patch('/models/{model}/toggle', [AdminAiManagementController::class, 'toggleModel'])->whereNumber('model')->name('models.toggle');
        Route::patch('/models/{model}/set-default', [AdminAiManagementController::class, 'setDefaultModel'])->whereNumber('model')->name('models.set-default');
        Route::delete('/models/{model}', [AdminAiManagementController::class, 'destroyModel'])->whereNumber('model')->name('models.destroy');

        Route::get('/usage', [AdminAiManagementController::class, 'usage'])->name('usage');
        Route::get('/reservations', [AdminAiManagementController::class, 'reservations'])->name('reservations.index');
        Route::post('/reservations/reconcile', [AdminAiManagementController::class, 'reconcileReservations'])->name('reservations.reconcile');
        Route::post('/reservations/{reservation}/release', [AdminAiManagementController::class, 'releaseReservation'])->name('reservations.release');
    });

Route::prefix('admin/credits')
    ->middleware(['auth:sanctum', 'admin'])
    ->name('admin.credits.')
    ->group(function () {
        Route::get('/transactions', [AdminAiManagementController::class, 'creditTransactions'])->name('transactions');
        Route::get('/packages', [AdminAiManagementController::class, 'creditPackages'])->name('packages');
        Route::post('/packages', [AdminAiManagementController::class, 'storeCreditPackage'])->name('packages.store');
        Route::put('/packages/{package}', [AdminAiManagementController::class, 'updateCreditPackage'])->whereNumber('package')->name('packages.update');
    });
