<?php

use App\Http\Controllers\AvatarController;
use App\Http\Controllers\MinerController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/avatar', [AvatarController::class, 'show'])->name('profile.avatar.show');
    Route::post('/profile/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:avatar-upload')
        ->name('profile.avatar.update');

    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::get('/miners/create', [MinerController::class, 'create'])->name('miners.create');
    Route::post('/miners', [MinerController::class, 'store'])->name('miners.store');
    Route::get('/miners/{miner}/pool', [MinerController::class, 'editPool'])->name('miners.pool.edit');
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-change')
        ->name('miners.pool.update');
});

require __DIR__.'/auth.php';
