<?php

use App\Http\Controllers\Api\Business\BusinessStaffBreakController;
use App\Http\Controllers\Api\Business\BusinessStaffController;
use App\Http\Controllers\Api\Business\BusinessStaffHoursController;
use App\Http\Controllers\Api\Business\BusinessStaffLeaveController;
use App\Http\Controllers\Api\Business\BusinessStaffServiceController;
use App\Models\Business;
use App\Models\Service;
use App\Models\StaffLeave;
use App\Models\User;
use App\Support\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('{business}/staff', [BusinessStaffController::class, 'index'])->whereUlid('business')->name('index');
Route::post('{business}/staff/invite', [BusinessStaffController::class, 'invite'])->whereUlid('business')->name('invite');
Route::patch('{business}/staff/{user}', [BusinessStaffController::class, 'update'])->whereUlid('business')->whereUlid('user')->name('update');
Route::post('{business}/staff/{user}/deactivate', [BusinessStaffController::class, 'deactivate'])->whereUlid('business')->whereUlid('user')->name('deactivate');
Route::missing(function (Request $request, ModelNotFoundException $exception): never {
    throw ApiException::notFound(match ($exception->getModel()) {
        Business::class => 'Business not found.',
        User::class => 'Staff user not found in this business.',
        Service::class => 'Service not found in this business.',
        StaffLeave::class => 'Staff leave not found in this business.',
        default => 'Resource not found.',
    });
})->group(function (): void {
    Route::get('{business}/staff/{user}/services', [BusinessStaffServiceController::class, 'index'])->whereUlid('business')->whereUlid('user')->name('services.index');
    Route::post('{business}/staff/{user}/services', [BusinessStaffServiceController::class, 'store'])->whereUlid('business')->whereUlid('user')->name('services.store');
    Route::match(['put', 'patch'], '{business}/staff/{user}/services', [BusinessStaffServiceController::class, 'update'])->whereUlid('business')->whereUlid('user')->name('services.update');
    Route::delete('{business}/staff/{user}/services/{service}', [BusinessStaffServiceController::class, 'destroy'])->whereUlid('business')->whereUlid('user')->whereUlid('service')->name('services.destroy');
    Route::get('{business}/staff/{user}/breaks', [BusinessStaffBreakController::class, 'index'])->whereUlid('business')->whereUlid('user')->name('breaks.index');
    Route::post('{business}/staff/{user}/breaks', [BusinessStaffBreakController::class, 'store'])->whereUlid('business')->whereUlid('user')->name('breaks.store');
    Route::put('{business}/staff/{user}/breaks', [BusinessStaffBreakController::class, 'update'])->whereUlid('business')->whereUlid('user')->name('breaks.update');
    Route::get('{business}/staff/{user}/hours', [BusinessStaffHoursController::class, 'show'])->whereUlid('business')->whereUlid('user')->name('hours.show');
    Route::put('{business}/staff/{user}/hours', [BusinessStaffHoursController::class, 'update'])->whereUlid('business')->whereUlid('user')->name('hours.update');
    Route::get('{business}/staff/{user}/leaves', [BusinessStaffLeaveController::class, 'index'])->whereUlid('business')->whereUlid('user')->name('leaves.index');
    Route::post('{business}/staff/{user}/leaves', [BusinessStaffLeaveController::class, 'store'])->whereUlid('business')->whereUlid('user')->name('leaves.store');
    Route::patch('{business}/staff/{user}/leaves/{leave}', [BusinessStaffLeaveController::class, 'update'])->whereUlid('business')->whereUlid('user')->whereUlid('leave')->name('leaves.update');
    Route::delete('{business}/staff/{user}/leaves/{leave}', [BusinessStaffLeaveController::class, 'destroy'])->whereUlid('business')->whereUlid('user')->whereUlid('leave')->name('leaves.destroy');
});
