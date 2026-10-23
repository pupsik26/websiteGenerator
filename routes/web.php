<?php

use App\Http\Controllers\MiniAppController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [MiniAppController::class, 'index']);

Route::get('/app', [MiniAppController::class, 'index'])->name('miniapp.index');

Route::get('/site/{slug}', [SiteController::class, 'show'])->name('site.show');
Route::get('/site/{slug}/privacy', [SiteController::class, 'privacy'])->name('site.privacy');

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
