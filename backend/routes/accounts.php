<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1,register');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:tabo-login');
    Route::post('forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:3,1,forgot');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1,reset');

    Route::middleware('auth')->group(function (): void {
        Route::post('verify-email', [EmailVerificationController::class, 'update'])->middleware('throttle:10,1,verify');
        Route::post('resend-verification', [EmailVerificationController::class, 'store'])->middleware('throttle:1,1,resend');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy']);
    });
});
