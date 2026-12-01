<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'customer' => new UserResource($this->whenLoaded('user')),
            'service' => new ServiceResource($this->whenLoaded('service')),
            'booked_service' => $this->whenLoaded('booking', function () {
                $item = $this->booking?->items->firstWhere('service_id', $this->service_id);
                if ($item === null) {
                    return null;
                }

                return [
                    'name' => $item->service_name_snapshot,
                    'service_prices' => [[
                        'duration_minutes' => $item->duration_minutes_snapshot,
                        'price_minor' => $item->unit_price_minor,
                        'currency' => $item->currency,
                    ]],
                ];
            }),
            'service_date' => $this->whenLoaded('booking', fn () => $this->booking?->appointment_date?->toDateString()),
            'staff' => $this->whenLoaded('booking', function () {
                $booking = $this->booking;
                if ($booking === null) {
                    return [];
                }

                $staff = $booking->assignedStaffMembers;
                if ($staff->isEmpty() && $booking->assignedStaff !== null) {
                    $staff = collect([$booking->assignedStaff]);
                }

                return $staff->map(fn ($user) => [
                    'id' => $user->getKey(),
                    'display_name' => $user->display_name,
                ])->values();
            }),
            'rating' => (int) $this->rating,
            'tag' => $this->tag,
            'comments' => $this->comments,
            'is_hidden' => (bool) $this->is_hidden,
            'business' => new BusinessResource($this->whenLoaded('business')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
