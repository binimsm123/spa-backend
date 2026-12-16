<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $location = $this->locations->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'about' => $this->about,
            'phone_number' => $this->phone_number,
            'years_of_experience' => $this->years_of_experience,
            'is_insured' => (bool) $this->is_insured,
            'guests_served' => $this->whenHas('guests_served', fn () => (int) $this->guests_served),
            'bookings_count' => $this->whenCounted('bookings'),
            'pending_booking_requests_count' => $this->whenCounted('pending_booking_requests'),
            'hero_image_url' => $this->hero_image_path ? url('storage/'.$this->hero_image_path) : null,
            'gallery_image_urls' => $this->gallery_image_urls ?? [],
            'status' => $this->status,
            'is_rejected' => $this->whenHas('is_rejected', fn () => (bool) $this->is_rejected),
            'signup_from' => $this->signup_from,
            'is_verified' => (bool) $this->is_verified,
            'is_online' => (bool) $this->is_online,
            'home_service' => (bool) $this->home_service,
            'location_service' => (bool) $this->location_service,
            'accepts_offline_bookings' => (bool) $this->accepts_offline_bookings,
            'staff_number' => (int) $this->staff_number,
            'outlet_number' => (int) $this->outlet_number,
            'rating_average' => (float) $this->rating_average,
            'rating_count' => (int) $this->rating_count,
            'created_at' => $this->created_at?->toIso8601String(),
            'locations' => $this->locations->map(fn ($location) => $location->only(['id', 'business_id', 'address', 'city', 'latitude', 'longitude', 'service_availability'])),
            'address' => $location?->address,
            'city' => $location?->city,
            'latitude' => $location?->latitude,
            'longitude' => $location?->longitude,
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'timezone' => $this->timezone,
            'hours' => $this->whenLoaded('hours', fn () => $this->hours->map(fn ($hour) => [
                'weekday' => (int) $hour->weekday,
                'opens_at' => $hour->opens_at?->format('H:i'),
                'closes_at' => $hour->closes_at?->format('H:i'),
                'is_closed' => (bool) $hour->is_closed,
            ])),
            'closures' => $this->whenLoaded('closures', fn () => $this->closures->map(fn ($closure) => [
                'id' => $closure->id,
                'starts_on' => $closure->starts_on?->toDateString(),
                'ends_on' => $closure->ends_on?->toDateString(),
                'reason' => $closure->reason,
            ])),
            'services' => ServiceResource::collection($this->whenLoaded('services')),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
            'reviews' => ReviewResource::collection($this->whenLoaded('reviews')),
        ];
    }
}
