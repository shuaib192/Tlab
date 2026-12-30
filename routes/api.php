<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ParentController;
use App\Http\Controllers\Api\StudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Teehive app API
|--------------------------------------------------------------------------
|
| Used by the phone app. Parents and children each sign in and get their own
| token; a child's token can never open a parent route.
|
*/

Route::prefix('v1')->group(function () {
    Route::middleware('throttle:app-login')->group(function () {
        Route::post('login/parent', [AuthController::class, 'parent']);
        Route::post('login/student', [AuthController::class, 'student']);
    });

    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

    Route::middleware(['auth:sanctum', 'app.role:parent'])->prefix('parent')->group(function () {
        Route::get('home', [ParentController::class, 'home']);
        Route::post('children/{child}/open', [AuthController::class, 'switchToChild']);
        Route::post('submissions/{submission}/review', [ParentController::class, 'review']);
        Route::post('messages', [ParentController::class, 'sendMessage']);
        Route::post('messages/read', [ParentController::class, 'readMessages']);
        Route::post('checkout', [ParentController::class, 'checkout']);
        Route::get('photos/{photo}', [ParentController::class, 'photo']);
    });

    Route::middleware(['auth:sanctum', 'app.role:student'])->prefix('student')->group(function () {
        Route::get('home', [StudentController::class, 'home']);
        Route::post('lessons/{lesson}/complete', [StudentController::class, 'completeLesson']);
        Route::post('assignments/{assignment}/submit', [StudentController::class, 'submitProject']);
    });
});
