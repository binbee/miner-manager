<?php

use App\Http\Controllers\AvatarController;
use App\Http\Controllers\MinerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TwoFactorController;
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

    // Enrolling an authenticator requires a recent password confirmation (15 minutes rather than
    // the default 3 hours), so a hijacked session cannot enrol the attacker's phone.
    Route::post('/profile/two-factor', [TwoFactorController::class, 'enable'])
        ->middleware('password.confirm:password.confirm,900')
        ->name('two-factor.enable');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->middleware(['password.confirm:password.confirm,900', 'throttle:two-factor'])
        ->name('two-factor.confirm');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->name('two-factor.recovery-codes');

    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::get('/miners/create', [MinerController::class, 'create'])->name('miners.create');
    Route::post('/miners', [MinerController::class, 'store'])->name('miners.store');
    Route::get('/miners/{miner}/pool', [MinerController::class, 'editPool'])->name('miners.pool.edit');
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-change')
        ->name('miners.pool.update');
});

require __DIR__.'/auth.php';
