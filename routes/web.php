<?php

use App\Http\Controllers\MiniAppController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [MiniAppController::class, 'index']);

Route::get('/app', [MiniAppController::class, 'index'])->name('miniapp.index');

Route::get('/site/{slug}', [SiteController::class, 'show'])->name('site.show');
