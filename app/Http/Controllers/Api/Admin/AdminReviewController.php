<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Business;
use App\Models\Review;
use App\Support\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminReviewController extends Controller
{
    use ApiResponse;

    private const REVIEW_RELATIONS = [
        'user', 'service', 'business', 'booking.items', 'booking.assignedStaff', 'booking.assignedStaffMembers',
    ];

    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        $query = Review::query()
            ->with(self::REVIEW_RELATIONS)
            ->when($request->query('business_id'), fn ($q, $id) => $q->where('business_id', $id))
            ->when($request->query('rating'), fn ($q, $r) => $q->where('rating', (int) $r))
            ->when($request->query('hidden') === 'true', fn ($q) => $q->where('is_hidden', true))
            ->when($request->query('hidden') === 'false', fn ($q) => $q->where('is_hidden', false))
            ->orderByDesc('created_at');

        return $this->paginated(ReviewResource::collection($query->paginate($perPage)));
    }

    public function show(Review $review): JsonResponse
    {
        $review->load(self::REVIEW_RELATIONS);

        return $this->resource(ReviewResource::make($review));
    }

    public function hide(Request $request, Review $review): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->updateVisibility($request, $review, true, $data['reason']);
    }

    public function restore(Request $request, Review $review): JsonResponse
    {
        return $this->updateVisibility($request, $review, false);
    }

    private function updateVisibility(Request $request, Review $review, bool $hidden, ?string $reason = null): JsonResponse
    {
        DB::transaction(function () use ($request, $review, $hidden, $reason): void {
            $business = Business::query()->lockForUpdate()->findOrFail($review->business_id);
            $review->refresh();
            $before = ['is_hidden' => $review->is_hidden];

            $review->forceFill([
                'is_hidden' => $hidden,
                'hidden_at' => $hidden ? now() : null,
                'hidden_by_user_id' => $hidden ? $request->user()->getKey() : null,
            ])->save();
            Review::updateBusinessRating($business);

            AuditLogger::record(
                $request->user(), $hidden ? 'review.hidden' : 'review.restored', 'review',
                $review->getKey(), $before, ['is_hidden' => $hidden], $reason,
            );
        }, 3);

        return $this->resource(ReviewResource::make($review->refresh()), $hidden ? 'Review hidden.' : 'Review restored.');
    }
}
