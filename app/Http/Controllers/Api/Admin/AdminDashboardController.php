<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Notification;
use App\Models\Offer;
use App\Models\Payment;
use App\Models\RewardPointTransaction;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    use ApiResponse;

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = [];

        if ($user->can('admin.businesses.manage')) {
            $businesses = Business::query()->withTrashed()->get(['id', 'status', 'is_online', 'is_verified']);
            $data['businesses'] = [
                'total_active' => $businesses->where('status', 'active')->count(),
                'online' => $businesses->where('is_online', true)->count(),
                'offline' => $businesses->where('is_online', false)->count(),
                'pending_verification' => $businesses->where('is_verified', false)->where('status', 'pending')->count(),
            ];
        }

        if ($user->can('admin.users.manage')) {
            $data['customers'] = User::role('customer')->count();
        }

        if ($user->can('admin.bookings.manage')) {
            $bookings = Booking::query()->get(['id', 'status']);
            $data['bookings'] = [
                'upcoming' => $bookings->whereIn('status', ['awaiting_payment', 'confirmed', 'in_progress'])->count(),
                'completed' => $bookings->where('status', 'completed')->count(),
                'cancelled' => $bookings->where('status', 'cancelled')->count(),
            ];
        }

        if ($user->can('admin.payments.manage')) {
            $data['payments'] = [
                'succeeded_total_minor' => (int) Payment::query()->where('status', 'succeeded')->sum('amount_minor'),
                'failed' => (int) Payment::query()->where('status', 'failed')->count(),
            ];
        }

        if ($user->can('admin.offers.manage')) {
            $data['offers'] = ['active' => Offer::query()->where('status', 'active')->count()];
        }

        if ($user->can('admin.rewards.manage')) {
            $data['rewards'] = [
                'issued' => (int) RewardPointTransaction::query()->where('points', '>', 0)->sum('points'),
                'redeemed' => abs((int) RewardPointTransaction::query()->where('points', '<', 0)->sum('points')),
            ];
        }

        if ($user->can('admin.notifications.manage')) {
            $data['unread_notifications'] = Notification::query()->whereNull('read_at')->count();
        }

        return $this->success((object) $data)->header('Cache-Control', 'private, no-store');
    }
}
