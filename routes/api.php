<?php

use Illuminate\Support\Facades\Route;

// Simple check that the API is up
Route::get('/ping', function () {
    return response()->json(['status' => 'ok']);
});
