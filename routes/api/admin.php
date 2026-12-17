<?php

use App\Http\Controllers\Api\Admin\AdminAuditController;
use App\Http\Controllers\Api\Admin\AdminBookingController;
use App\Http\Controllers\Api\Admin\AdminBusinessController;
use App\Http\Controllers\Api\Admin\AdminCatalogController;
use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\AdminHomeBannerController;
use App\Http\Controllers\Api\Admin\AdminNotificationController;
use App\Http\Controllers\Api\Admin\AdminOfferController;
use App\Http\Controllers\Api\Admin\AdminPaymentController;
use App\Http\Controllers\Api\Admin\AdminReportController;
use App\Http\Controllers\Api\Admin\AdminReviewController;
use App\Http\Controllers\Api\Admin\AdminRewardController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Business\BusinessOnboardingController;
use App\Http\Controllers\Api\Business\BusinessServiceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:admin', 'permission:admin.dashboard.view'])->prefix('admin')->group(function (): void {
    Route::get('dashboard', [AdminDashboardController::class, 'overview']);

    Route::middleware(['role:superadmin', 'permission:admin.roles.manage'])->group(function (): void {
        Route::get('roles', [AdminUserController::class, 'roles']);
        Route::post('roles', [AdminUserController::class, 'saveRole']);
        Route::patch('roles/{role}', [AdminUserController::class, 'saveRole'])->whereNumber('role');
        Route::get('admin-users', [AdminUserController::class, 'admins']);
        Route::post('admin-users', [AdminUserController::class, 'storeAdmin']);
        Route::delete('admin-users/{user}', [AdminUserController::class, 'destroyAdmin'])->whereUlid('user');
        Route::patch('users/{user}/roles', [AdminUserController::class, 'setRoles'])->whereUlid('user');
    });

    // Users
    Route::middleware('permission:admin.users.manage')->group(function (): void {
        Route::get('customers', [AdminUserController::class, 'customers']);
        Route::get('users', [AdminUserController::class, 'index']);
        Route::get('users/{user}', [AdminUserController::class, 'show'])->whereUlid('user');
        Route::put('customers/{user}/avatar', [AdminUserController::class, 'updateCustomerAvatar'])->whereUlid('user');
        Route::patch('users/{user}/status', [AdminUserController::class, 'setEnabled'])->whereUlid('user');
    });

    // Businesses
    Route::middleware('permission:admin.businesses.manage')->group(function (): void {
        Route::prefix('businesses')->name('admin.businesses.staff.')->group(base_path('routes/api/staff.php'));
        Route::get('businesses', [AdminBusinessController::class, 'index']);
        Route::post('businesses', [AdminBusinessController::class, 'store']);
        Route::get('businesses/{business}', [AdminBusinessController::class, 'show'])->whereUlid('business');
        Route::patch('businesses/{business}', [AdminBusinessController::class, 'update'])->whereUlid('business');
        Route::delete('businesses/{business}', [AdminBusinessController::class, 'destroy'])->whereUlid('business');
        Route::post('businesses/{business}/owner-password', [AdminBusinessController::class, 'resetOwnerPassword'])
            ->middleware('permission:admin.users.manage')->whereUlid('business');
        Route::put('businesses/{business}/hours', [AdminBusinessController::class, 'updateHours'])->whereUlid('business');
        Route::post('businesses/{business}/closures', [AdminBusinessController::class, 'addClosure'])->whereUlid('business');
        Route::patch('businesses/{business}/closures/{closure}', [AdminBusinessController::class, 'updateClosure'])->whereUlid('business')->whereUlid('closure')->scopeBindings();
        Route::delete('businesses/{business}/closures/{closure}', [AdminBusinessController::class, 'removeClosure'])->whereUlid('business')->whereUlid('closure')->scopeBindings();
        Route::get('businesses/{business}/onboarding/documents/{document}', [BusinessOnboardingController::class, 'document'])->whereUlid('business')->name('admin.businesses.onboarding.document');
        Route::get('businesses/{business}/documents/{document}', [AdminBusinessController::class, 'document'])->whereUlid('business')->name('admin.businesses.documents.show');
        Route::patch('businesses/{business}/state', [AdminBusinessController::class, 'changeState'])->whereUlid('business');
    });

    Route::middleware('permission:admin.banners.manage')->group(function (): void {
        Route::get('home-banners', [AdminHomeBannerController::class, 'index']);
        Route::post('home-banners', [AdminHomeBannerController::class, 'store']);
        Route::get('home-banners/{homeBanner}', [AdminHomeBannerController::class, 'show'])->whereNumber('homeBanner');
        Route::patch('home-banners/{homeBanner}', [AdminHomeBannerController::class, 'update'])->whereNumber('homeBanner');
        Route::patch('home-banners/{homeBanner}/visibility', [AdminHomeBannerController::class, 'visibility'])->whereNumber('homeBanner');
        Route::delete('home-banners/{homeBanner}', [AdminHomeBannerController::class, 'destroy'])->whereNumber('homeBanner');
    });

    // Catalog
    Route::middleware('permission:admin.catalog.manage')->group(function (): void {
        Route::get('catalog/businesses', [AdminBookingController::class, 'businesses']);
        Route::get('categories', [AdminCatalogController::class, 'categories']);
        Route::post('categories', [AdminCatalogController::class, 'storeCategory']);
        Route::patch('categories/{category}', [AdminCatalogController::class, 'updateCategory'])->whereUlid('category');
        Route::get('businesses/{business}/service-categories', [BusinessServiceController::class, 'categories'])->whereUlid('business')->name('admin.businesses.services.categories');
        Route::post('businesses/{business}/services', [BusinessServiceController::class, 'store'])->whereUlid('business')->name('admin.businesses.services.store');
        Route::patch('businesses/{business}/services/{service}', [BusinessServiceController::class, 'update'])->whereUlid('business')->whereUlid('service')->name('admin.businesses.services.update');
        Route::get('services', [AdminCatalogController::class, 'services']);
        Route::patch('services/{service}', [AdminCatalogController::class, 'updateService'])->whereUlid('service');
        Route::delete('services/{service}', [AdminCatalogController::class, 'destroyService'])->whereUlid('service');
    });

    // Bookings
    Route::middleware('permission:admin.bookings.manage')->group(function (): void {
        Route::get('bookings', [AdminBookingController::class, 'index']);
        Route::get('bookings/businesses', [AdminBookingController::class, 'businesses']);
        Route::get('bookings/requests', [AdminBookingController::class, 'requests']);
        Route::get('bookings/requests/{bookingRequest}/availability', [AdminBookingController::class, 'requestAvailability'])->whereUlid('bookingRequest');
        Route::patch('bookings/requests/{bookingRequest}', [AdminBookingController::class, 'reviewRequest'])->whereUlid('bookingRequest');
        Route::get('bookings/{booking}', [AdminBookingController::class, 'show'])->whereUlid('booking');
        Route::patch('bookings/{booking}/visibility', [AdminBookingController::class, 'updateVisibility'])->whereUlid('booking');
        Route::patch('bookings/requests/{bookingRequest}/visibility', [AdminBookingController::class, 'updateRequestVisibility'])->whereUlid('bookingRequest');
        Route::patch('bookings/{booking}/status', [AdminBookingController::class, 'updateStatus'])->whereUlid('booking');
        Route::get('bookings/{booking}/staff-suggestions', [AdminBookingController::class, 'staffSuggestions'])->whereUlid('booking');
        Route::patch('bookings/{booking}/staff', [AdminBookingController::class, 'reassignStaff'])->whereUlid('booking');
    });

    // Payments
    Route::middleware('permission:admin.payments.manage')->group(function (): void {
        Route::get('payments', [AdminPaymentController::class, 'index']);
        Route::get('payments/{payment}', [AdminPaymentController::class, 'show'])->whereUlid('payment');
        Route::post('payments/{payment}/refund', [AdminPaymentController::class, 'refund'])->whereUlid('payment');
    });

    // Offers
    Route::middleware('permission:admin.offers.manage')->group(function (): void {
        Route::get('offers/businesses', [AdminBookingController::class, 'businesses']);
        Route::get('offers/businesses/{business}/services', [AdminOfferController::class, 'services'])->whereUlid('business');
        Route::get('offers', [AdminOfferController::class, 'index']);
        Route::post('offers', [AdminOfferController::class, 'store']);
        Route::patch('offers/{offer}', [AdminOfferController::class, 'update'])->whereUlid('offer');
        Route::delete('offers/{offer}', [AdminOfferController::class, 'destroy'])->whereUlid('offer');
        Route::post('offers/{offer}/expire', [AdminOfferController::class, 'expire'])->whereUlid('offer');
    });

    // Rewards
    Route::middleware('permission:admin.rewards.manage')->group(function (): void {
        Route::get('rewards/configurations', [AdminRewardController::class, 'configurations']);
        Route::post('rewards/configurations', [AdminRewardController::class, 'storeConfiguration']);
        Route::get('rewards/transactions', [AdminRewardController::class, 'transactions']);
        Route::post('users/{user}/rewards/adjust', [AdminRewardController::class, 'adjust'])->whereUlid('user');
    });

    // Reviews
    Route::middleware('permission:admin.reviews.moderate')->group(function (): void {
        Route::get('reviews', [AdminReviewController::class, 'index']);
        Route::get('reviews/{review}', [AdminReviewController::class, 'show'])->whereUlid('review');
        Route::post('reviews/{review}/hide', [AdminReviewController::class, 'hide'])->whereUlid('review');
        Route::post('reviews/{review}/restore', [AdminReviewController::class, 'restore'])->whereUlid('review');
    });

    // Notifications
    Route::middleware('permission:admin.notifications.manage')->group(function (): void {
        Route::get('notifications', [AdminNotificationController::class, 'index']);
        Route::patch('notifications/{notification}/read', [AdminNotificationController::class, 'markRead'])->whereUlid('notification');
    });
    Route::middleware('permission:admin.announcements.send')->post('announcements', [AdminNotificationController::class, 'announce']);

    // Reports
    Route::middleware('permission:admin.reports.view')->prefix('reports')->group(function (): void {
        Route::get('bookings', [AdminReportController::class, 'bookings']);
        Route::get('payments', [AdminReportController::class, 'payments']);
        Route::get('popular-services', [AdminReportController::class, 'popularServices']);
        Route::get('business-performance', [AdminReportController::class, 'businessPerformance']);
        Route::get('reviews', [AdminReportController::class, 'reviews']);
        Route::get('offers', [AdminReportController::class, 'offers']);
    });

    // Audit log
    Route::middleware('permission:admin.audit.view')->get('audit-logs', [AdminAuditController::class, 'index']);
});
