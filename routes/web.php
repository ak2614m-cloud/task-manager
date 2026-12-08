<?php

use Illuminate\Support\Facades\Route;

// This project is an API only. The React app lives in /frontend.
Route::get('/', function () {
    return response()->json(['app' => 'Task Manager API', 'docs' => 'See README.md']);
});
