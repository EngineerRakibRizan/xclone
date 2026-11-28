<?php

use Illuminate\Support\Facades\Route;

// The API has no web pages. The web app lives in ../web.
Route::get('/', fn () => response()->json(['name' => config('app.name').' API', 'status' => 'ok']));
