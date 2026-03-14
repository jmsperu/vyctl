<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ConfigController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NodeController;
use Illuminate\Support\Facades\Route;

// Auth
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

Route::post('logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

// App
Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // Nodes
    Route::resource('nodes', NodeController::class)->except('show');
    Route::post('nodes/{node}/switch', [NodeController::class, 'switchNode'])->name('nodes.switch');
    Route::post('nodes/{node}/default', [NodeController::class, 'setDefault'])->name('nodes.default');

    // Config actions
    Route::post('config/commit', [ConfigController::class, 'commit'])->name('config.commit');
    Route::post('config/confirm', [ConfigController::class, 'confirm'])->name('config.confirm');
    Route::post('config/save', [ConfigController::class, 'save'])->name('config.save');
    Route::post('config/discard', [ConfigController::class, 'discard'])->name('config.discard');
});
