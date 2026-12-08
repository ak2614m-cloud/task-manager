<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

// Simple check that the API is up
Route::get('/ping', function () {
    return response()->json(['status' => 'ok']);
});

// Public auth routes
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/refresh', [AuthController::class, 'refresh']);

// Everything below needs a valid token
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // GET/POST /tasks, GET/PUT/PATCH/DELETE /tasks/{id}
    Route::apiResource('tasks', TaskController::class);

    // Admin only (checked inside the controller)
    Route::get('/admin/stats', [AdminController::class, 'stats']);

    // Turn a sentence into a task draft using Claude
    Route::post('/ai/parse-task', [AiController::class, 'parseTask']);
});
