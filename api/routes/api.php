<?php

use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DiscoverController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\Manage\ManageController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NetworkController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\UserController;
use App\Networks\NetworkEditor;
use Illuminate\Support\Facades\Route;

// Every request is for one network, named by the X-Network header.
Route::prefix('v1')->middleware('network')->group(function () {

    Route::get('network', [NetworkController::class, 'show']);
    Route::get('network/pages/{page}', [NetworkController::class, 'page'])->whereIn('page', ['terms', 'privacy']);

    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
        Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('auth/reset-password', [AuthController::class, 'resetPassword']);
        Route::post('auth/verify-email', [AuthController::class, 'verifyEmail']);
    });

    Route::get('interests', [DiscoverController::class, 'interests']);

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/resend-verification', [AuthController::class, 'resendVerification'])->middleware('throttle:auth');

        Route::get('me', [MeController::class, 'show']);
        Route::patch('me', [MeController::class, 'update']);
        Route::put('me/interests', [MeController::class, 'interests']);
        Route::post('me/avatar', [MeController::class, 'avatar']);
        Route::post('me/cover', [MeController::class, 'cover']);

        Route::get('feed', [FeedController::class, 'index']);
        Route::get('suggestions', [DiscoverController::class, 'suggestions']);
        Route::get('trends', [DiscoverController::class, 'trends']);
        Route::get('search', [DiscoverController::class, 'search']);

        Route::get('users/{username}', [UserController::class, 'show']);
        Route::get('users/{username}/posts', [UserController::class, 'posts']);
        Route::get('users/{username}/followers', [UserController::class, 'followers']);
        Route::get('users/{username}/following', [UserController::class, 'following']);
        Route::post('users/{username}/follow', [UserController::class, 'follow']);
        Route::delete('users/{username}/follow', [UserController::class, 'unfollow']);

        Route::post('posts', [PostController::class, 'store'])->middleware('throttle:posting');
        Route::get('posts/{id}', [PostController::class, 'show'])->whereNumber('id');
        Route::get('posts/{id}/replies', [PostController::class, 'replies'])->whereNumber('id');
        Route::delete('posts/{id}', [PostController::class, 'destroy'])->whereNumber('id');
        Route::post('posts/{id}/like', [PostController::class, 'like'])->whereNumber('id');
        Route::delete('posts/{id}/like', [PostController::class, 'unlike'])->whereNumber('id');
        Route::post('posts/{id}/repost', [PostController::class, 'repost'])->whereNumber('id');
        Route::delete('posts/{id}/repost', [PostController::class, 'undoRepost'])->whereNumber('id');

        // This network's own administrators.
        Route::prefix('manage')->middleware('network.admin')->group(function () {
            Route::get('overview', [ManageController::class, 'overview']);
            Route::get('network', [ManageController::class, 'network']);
            Route::patch('network', [ManageController::class, 'updateNetwork']);
            Route::post('network/images/{kind}', [ManageController::class, 'storeImage'])->whereIn('kind', NetworkEditor::IMAGE_KINDS);
            Route::delete('network/images/{kind}', [ManageController::class, 'removeImage'])->whereIn('kind', NetworkEditor::IMAGE_KINDS);
            Route::put('integrations', [ManageController::class, 'updateIntegrations']);
            Route::post('integrations/test-ai', [ManageController::class, 'testAi'])->middleware('throttle:auth');
            Route::post('integrations/test-email', [ManageController::class, 'testEmail'])->middleware('throttle:auth');
            Route::get('members', [ManageController::class, 'members']);
            Route::patch('members/{id}', [ManageController::class, 'updateMember'])->whereNumber('id');
            Route::delete('posts/{id}', [ManageController::class, 'destroyPost'])->whereNumber('id');
        });
    });
});

// The platform owner's dashboard. No network: it works across all of them.
Route::prefix('admin/v1')->group(function () {
    Route::post('auth/login', [Admin\AuthController::class, 'login'])->middleware('throttle:auth');

    Route::middleware(['auth:sanctum', 'platform.admin', 'throttle:api'])->group(function () {
        Route::get('me', [Admin\AuthController::class, 'me']);
        Route::post('auth/logout', [Admin\AuthController::class, 'logout']);

        Route::get('overview', [Admin\OverviewController::class, 'show']);

        Route::get('networks', [Admin\NetworkController::class, 'index']);
        Route::post('networks', [Admin\NetworkController::class, 'store']);
        Route::get('networks/{id}', [Admin\NetworkController::class, 'show'])->whereNumber('id');
        Route::patch('networks/{id}', [Admin\NetworkController::class, 'update'])->whereNumber('id');
        Route::post('networks/{id}/suspend', [Admin\NetworkController::class, 'suspend'])->whereNumber('id');
        Route::post('networks/{id}/reactivate', [Admin\NetworkController::class, 'reactivate'])->whereNumber('id');
        Route::get('networks/{id}/ai-accounts', [Admin\NetworkController::class, 'aiAccounts'])->whereNumber('id');
        Route::post('networks/{id}/ai-accounts', [Admin\NetworkController::class, 'createAiAccounts'])->whereNumber('id');
        Route::patch('networks/{id}/ai-accounts/{account}', [Admin\NetworkController::class, 'pauseAiAccount'])->whereNumber(['id', 'account']);
        Route::delete('networks/{id}/ai-accounts/{account}', [Admin\NetworkController::class, 'deleteAiAccount'])->whereNumber(['id', 'account']);
        Route::post('networks/{id}/administrators', [Admin\NetworkController::class, 'addAdministrator'])->whereNumber('id');
        Route::post('networks/{id}/images/{kind}', [Admin\NetworkController::class, 'storeImage'])->whereNumber('id')->whereIn('kind', NetworkEditor::IMAGE_KINDS);
        Route::delete('networks/{id}/images/{kind}', [Admin\NetworkController::class, 'removeImage'])->whereNumber('id')->whereIn('kind', NetworkEditor::IMAGE_KINDS);

        Route::get('settings', [Admin\SettingsController::class, 'show']);
        Route::put('settings', [Admin\SettingsController::class, 'update']);
        Route::post('settings/test-ai', [Admin\SettingsController::class, 'testAi']);
        Route::post('settings/test-email', [Admin\SettingsController::class, 'testEmail']);
    });
});
