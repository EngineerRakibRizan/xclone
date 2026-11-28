<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DiscoverController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NetworkController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

// Every request is for one network, named by the X-Network header.
Route::prefix('v1')->middleware('network')->group(function () {

    Route::get('network', [NetworkController::class, 'show']);

    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
    });

    Route::get('interests', [DiscoverController::class, 'interests']);

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);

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
    });
});
