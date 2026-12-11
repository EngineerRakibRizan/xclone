<?php

use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConsoleController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DiscoverController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\Manage\ManageController;
use App\Http\Controllers\Api\V1\Manage\StaffController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NetworkController;
use App\Http\Controllers\Api\V1\NewsController;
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
        Route::post('auth/handoff', [AuthController::class, 'handoff']);
    });

    Route::get('interests', [DiscoverController::class, 'interests']);

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/resend-verification', [AuthController::class, 'resendVerification'])->middleware('throttle:auth');

        Route::get('me', [MeController::class, 'show']);
        Route::patch('me', [MeController::class, 'update']);
        Route::put('me/password', [MeController::class, 'password'])->middleware('throttle:auth');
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
        Route::post('media', [\App\Http\Controllers\Api\V1\MediaController::class, 'store'])->middleware('throttle:posting');
        Route::get('posts/{id}', [PostController::class, 'show'])->whereNumber('id');
        Route::get('posts/{id}/replies', [PostController::class, 'replies'])->whereNumber('id');
        Route::delete('posts/{id}', [PostController::class, 'destroy'])->whereNumber('id');
        Route::post('posts/{id}/like', [PostController::class, 'like'])->whereNumber('id');
        Route::delete('posts/{id}/like', [PostController::class, 'unlike'])->whereNumber('id');
        Route::post('posts/{id}/repost', [PostController::class, 'repost'])->whereNumber('id');
        Route::post('posts/{id}/report', [PostController::class, 'report'])->whereNumber('id')->middleware('throttle:posting');
        Route::delete('posts/{id}/repost', [PostController::class, 'undoRepost'])->whereNumber('id');
        Route::post('posts/{id}/bookmark', [PostController::class, 'bookmark'])->whereNumber('id');
        Route::delete('posts/{id}/bookmark', [PostController::class, 'removeBookmark'])->whereNumber('id');
        Route::get('bookmarks', [PostController::class, 'bookmarks']);
        Route::post('posts/views', [PostController::class, 'views']);

        Route::get('news', [NewsController::class, 'index']);
        Route::get('news/{id}', [NewsController::class, 'show'])->whereNumber('id');
        Route::get('news/{id}/posts', [NewsController::class, 'posts'])->whereNumber('id');

        // Private messages. Only the two participants can read a conversation.
        Route::get('conversations', [ConversationController::class, 'index']);
        Route::get('conversations/unread', [ConversationController::class, 'unread']);
        Route::post('conversations', [ConversationController::class, 'store']);
        Route::get('conversations/{id}', [ConversationController::class, 'show'])->whereNumber('id');
        Route::post('conversations/{id}/messages', [ConversationController::class, 'send'])->whereNumber('id')->middleware('throttle:messaging');

        // The operator console: conversations members hold with AI accounts.
        Route::prefix('console')->middleware('network.operator')->group(function () {
            Route::get('summary', [ConsoleController::class, 'summary']);
            Route::get('conversations', [ConsoleController::class, 'index']);
            Route::get('conversations/{id}', [ConsoleController::class, 'show'])->whereNumber('id');
            Route::post('conversations/{id}/reply', [ConsoleController::class, 'reply'])->whereNumber('id')->middleware('throttle:messaging');
            Route::post('conversations/{id}/suggest', [ConsoleController::class, 'suggest'])->whereNumber('id')->middleware('throttle:suggestions');
            Route::put('conversations/{id}/assignee', [ConsoleController::class, 'assign'])->whereNumber('id');
            Route::post('conversations/{id}/notes', [ConsoleController::class, 'addNote'])->whereNumber('id');
            Route::post('conversations/{id}/settle', [ConsoleController::class, 'settle'])->whereNumber('id');
        });

        // This network's own administrators.
        // The business's team (administrators and operators): what members
        // write, publishing as the business, moderation, and members.
        Route::prefix('manage')->middleware('network.operator')->group(function () {
            Route::get('badges', [StaffController::class, 'badges']);
            Route::get('activity', [StaffController::class, 'activity']);
            Route::post('activity/seen', [StaffController::class, 'seen']);
            Route::get('posts', [StaffController::class, 'posts']);
            Route::post('posts', [StaffController::class, 'publish'])->middleware('throttle:posting');
            Route::delete('posts/{id}', [StaffController::class, 'destroyPost'])->whereNumber('id');
            Route::put('pinned', [StaffController::class, 'pin']);
            Route::get('reports', [StaffController::class, 'reports']);
            Route::post('reports/{post}', [StaffController::class, 'settleReports'])->whereNumber('post');
            Route::get('members', [ManageController::class, 'members']);
            Route::patch('members/{id}', [ManageController::class, 'updateMember'])->whereNumber('id');
        });

        Route::prefix('manage')->middleware('network.admin')->group(function () {
            Route::get('overview', [ManageController::class, 'overview']);
            Route::get('network', [ManageController::class, 'network']);
            Route::patch('network', [ManageController::class, 'updateNetwork']);
            Route::post('network/images/{kind}', [ManageController::class, 'storeImage'])->whereIn('kind', NetworkEditor::IMAGE_KINDS);
            Route::delete('network/images/{kind}', [ManageController::class, 'removeImage'])->whereIn('kind', NetworkEditor::IMAGE_KINDS);
            Route::put('integrations', [ManageController::class, 'updateIntegrations']);
            Route::post('integrations/test-ai', [ManageController::class, 'testAi'])->middleware('throttle:auth');
            Route::post('integrations/test-email', [ManageController::class, 'testEmail'])->middleware('throttle:auth');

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
        Route::delete('networks/{id}', [Admin\NetworkController::class, 'destroy'])->whereNumber('id');
        Route::get('networks/{id}/staff', [Admin\NetworkController::class, 'staff'])->whereNumber('id');
        Route::post('networks/{id}/staff', [Admin\NetworkController::class, 'addStaff'])->whereNumber('id');
        Route::patch('networks/{id}/staff/{user}', [Admin\NetworkController::class, 'setStaffRole'])->whereNumber(['id', 'user']);
        Route::put('networks/{id}/staff/{user}/password', [Admin\NetworkController::class, 'setStaffPassword'])->whereNumber(['id', 'user']);
        Route::post('networks/{id}/enter', [Admin\NetworkController::class, 'enter'])->whereNumber('id');
        Route::get('reports', [Admin\MonitorController::class, 'reports']);
        Route::post('reports/{post}', [Admin\MonitorController::class, 'settleReports'])->whereNumber('post');
        Route::post('networks/{id}/transfer', [Admin\NetworkController::class, 'transfer'])->whereNumber('id');
        Route::post('networks/{id}/wipe', [Admin\NetworkController::class, 'wipe'])->whereNumber('id');
        Route::post('networks/{id}/reactivate', [Admin\NetworkController::class, 'reactivate'])->whereNumber('id');
        Route::get('networks/{id}/ai-accounts', [Admin\NetworkController::class, 'aiAccounts'])->whereNumber('id');
        Route::post('networks/{id}/ai-accounts', [Admin\NetworkController::class, 'createAiAccounts'])->whereNumber('id');
        Route::patch('networks/{id}/ai-accounts/{account}', [Admin\NetworkController::class, 'pauseAiAccount'])->whereNumber(['id', 'account']);
        Route::delete('networks/{id}/ai-accounts/{account}', [Admin\NetworkController::class, 'deleteAiAccount'])->whereNumber(['id', 'account']);
        Route::post('networks/{id}/administrators', [Admin\NetworkController::class, 'addAdministrator'])->whereNumber('id');
        Route::post('networks/{id}/images/{kind}', [Admin\NetworkController::class, 'storeImage'])->whereNumber('id')->whereIn('kind', NetworkEditor::IMAGE_KINDS);
        Route::delete('networks/{id}/images/{kind}', [Admin\NetworkController::class, 'removeImage'])->whereNumber('id')->whereIn('kind', NetworkEditor::IMAGE_KINDS);

        Route::get('profiles', [Admin\ProfilesController::class, 'index']);
        Route::post('profiles', [Admin\ProfilesController::class, 'store']);
        Route::post('profiles/wipe', [Admin\ProfilesController::class, 'wipe']);
        Route::get('profiles/batches/{id}', [Admin\ProfilesController::class, 'batch'])->whereNumber('id');
        Route::get('avatars', [Admin\AvatarsController::class, 'index']);
        Route::post('avatars', [Admin\AvatarsController::class, 'store']);
        Route::put('avatars/settings', [Admin\AvatarsController::class, 'settings']);
        Route::post('avatars/test', [Admin\AvatarsController::class, 'test']);
        Route::post('avatars/stop', [Admin\AvatarsController::class, 'stop']);
        Route::post('avatars/library', [Admin\AvatarsController::class, 'upload']);
        Route::delete('avatars/library', [Admin\AvatarsController::class, 'removeUnused']);
        Route::post('avatars/clear', [Admin\AvatarsController::class, 'clear']);
        Route::get('users', [Admin\MonitorController::class, 'users']);
        Route::patch('users/{id}', [Admin\MonitorController::class, 'updateUser'])->whereNumber('id');
        Route::get('ai-activity', [Admin\MonitorController::class, 'aiActivity']);
        Route::get('messages', [Admin\MonitorController::class, 'messages']);

        Route::get('writing', [Admin\WritingController::class, 'show']);
        Route::put('writing', [Admin\WritingController::class, 'update']);
        Route::post('writing/preview', [Admin\WritingController::class, 'preview'])->middleware('throttle:10,1');
        Route::get('networks/{id}/writing', [Admin\WritingController::class, 'showNetwork'])->whereNumber('id');
        Route::put('networks/{id}/writing', [Admin\WritingController::class, 'updateNetwork'])->whereNumber('id');
        Route::get('settings', [Admin\SettingsController::class, 'show']);
        Route::post('settings/test-feed', [Admin\SettingsController::class, 'testFeed']);
        Route::put('settings', [Admin\SettingsController::class, 'update']);
        Route::post('settings/test-ai', [Admin\SettingsController::class, 'testAi']);
        Route::post('settings/test-email', [Admin\SettingsController::class, 'testEmail']);
    });
});
