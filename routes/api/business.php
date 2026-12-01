<?php

use App\Http\Controllers\Api\Business\BusinessBookingController;
use App\Http\Controllers\Api\Business\BusinessBookingStaffController;
use App\Http\Controllers\Api\Business\BusinessOfferController;
use App\Http\Controllers\Api\Business\BusinessOnboardingController;
use App\Http\Controllers\Api\Business\BusinessProfileController;
use App\Http\Controllers\Api\Business\BusinessServiceController;
use App\Models\Business;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('business')->group(function (): void {
    Route::get('onboarding', [BusinessOnboardingController::class, 'show']);
    Route::post('onboarding', [BusinessOnboardingController::class, 'submit'])->name('business.onboarding.submit');
    Route::post('onboarding/resubmit', [BusinessOnboardingController::class, 'submit'])->name('business.onboarding.resubmit');
    Route::get('{business}/documents/{document}', [BusinessProfileController::class, 'document'])->whereUlid('business')->name('business.documents.show');
    Route::get('my', [BusinessProfileController::class, 'myBusinesses']);
    Route::get('{business}', [BusinessProfileController::class, 'show'])->whereUlid('business');
    Route::patch('{business}', [BusinessProfileController::class, 'update'])->whereUlid('business');
    Route::patch('{business}/toggleStatus', [BusinessProfileController::class, 'toggleStatus'])->whereUlid('business');
    // Hours + closures
    Route::put('{business}/hours', [BusinessProfileController::class, 'updateHours'])->whereUlid('business');
    Route::post('{business}/closures', [BusinessProfileController::class, 'addClosures'])->whereUlid('business');
    Route::delete('{business}/closures/{closure}', [BusinessProfileController::class, 'removeClosure'])->whereUlid('business')->whereUlid('closure');

    // Services
    Route::get('{business}/service-categories', [BusinessServiceController::class, 'categories'])->whereUlid('business');
    Route::get('{business}/services', [BusinessServiceController::class, 'index'])->whereUlid('business');
    Route::post('{business}/services', [BusinessServiceController::class, 'store'])->whereUlid('business');
    Route::get('{business}/services/{service}', [BusinessServiceController::class, 'show'])->whereUlid('business')->whereUlid('service');
    Route::patch('{business}/services/{service}', [BusinessServiceController::class, 'update'])->whereUlid('business')->whereUlid('service');
    Route::delete('{business}/services/{service}', [BusinessServiceController::class, 'destroy'])->whereUlid('business')->whereUlid('service');

    // Roster records do not grant account access or business membership.
    // Route::get('{business}/staff-roster', [BusinessRosterController::class, 'index'])->whereUlid('business');
    // Route::post('{business}/staff-roster', [BusinessRosterController::class, 'store'])->whereUlid('business');
    // Route::get('{business}/staff-roster/{staff}', [BusinessRosterController::class, 'show'])->whereUlid('business')->whereUlid('staff');
    // Route::patch('{business}/staff-roster/{staff}', [BusinessRosterController::class, 'update'])->whereUlid('business')->whereUlid('staff');
    // Route::delete('{business}/staff-roster/{staff}', [BusinessRosterController::class, 'destroy'])->whereUlid('business')->whereUlid('staff');
    // Route::get('{business}/staff-roster/{staff}/avatar', [BusinessRosterController::class, 'avatar'])->whereUlid('business')->whereUlid('staff')->name('business.staff-roster.avatar');

    Route::name('business.staff.')->group(base_path('routes/api/staff.php'));

    // Booking requests + bookings
    Route::get('{business}/bookings/requests', [BusinessBookingController::class, 'requests'])->whereUlid('business');
    Route::post('{business}/bookings/requests/{booking_request}/approve', [BusinessBookingController::class, 'approve'])->whereUlid('business')->whereUlid('booking_request');
    Route::post('{business}/bookings/requests/{booking_request}/reject', [BusinessBookingController::class, 'reject'])->whereUlid('business')->whereUlid('booking_request');
    Route::get('{business}/bookings', [BusinessBookingController::class, 'index'])->whereUlid('business');
    Route::get('{business}/bookings/{booking}/staff-suggestions', [BusinessBookingStaffController::class, 'suggestions'])->whereUlid('business')->whereUlid('booking');
    Route::put('{business}/bookings/{booking}/staff', [BusinessBookingStaffController::class, 'update'])->whereUlid('business')->whereUlid('booking');
    Route::patch('{business}/bookings/{booking}/visibility', [BusinessBookingController::class, 'updateVisibility'])->whereUlid('business')->whereUlid('booking');
    Route::patch('{business}/bookings/requests/{booking_request}/visibility', [BusinessBookingController::class, 'updateRequestVisibility'])->whereUlid('business')->whereUlid('booking_request');
    Route::patch('{business}/bookings/{booking}/status', [BusinessBookingController::class, 'updateStatus'])->whereUlid('business')->whereUlid('booking');

    // Offers
    Route::get('{business}/offers', [BusinessOfferController::class, 'index'])->whereUlid('business');
    Route::post('{business}/offers', [BusinessOfferController::class, 'store'])->whereUlid('business');
    Route::patch('{business}/offers/{offer}', [BusinessOfferController::class, 'update'])->whereUlid('business')->whereUlid('offer');
    Route::delete('{business}/offers/{offer}', [BusinessOfferController::class, 'destroy'])->whereUlid('business')->whereUlid('offer');
});
