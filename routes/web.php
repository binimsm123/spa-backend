<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function (): void {
    Route::view('/', 'site.home')->name('site.home');
    Route::view('/privacy-policy', 'site.privacy')->name('site.privacy');
    Route::view('/kyc/location-picker', 'site.kyc-location-picker')->name('site.kyc-location-picker');
});
