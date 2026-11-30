<?php

use Illuminate\Support\Facades\Route;

// No closures: routes must stay cacheable (php artisan route:cache).
Route::view('/', 'welcome');
