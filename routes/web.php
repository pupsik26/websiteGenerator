<?php

use App\Http\Controllers\MiniAppController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/app', [MiniAppController::class, 'index'])->name('miniapp.index');
