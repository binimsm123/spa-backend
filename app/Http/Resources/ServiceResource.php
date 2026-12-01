<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'is_favourite' => $this->whenHas('is_favourite', fn () => (bool) $this->is_favourite),
            'video_urls' => $this->video_urls ?? [],
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn ($photo) => [
                'id' => $photo->id, 'url' => url('storage/'.$photo->path),
            ])),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'service_prices' => ServicePriceResource::collection($this->whenLoaded('currentPrices')),
            'assigned_staff' => $this->whenLoaded('staffMemberships', fn () => $this->staffMemberships
                ->filter(fn ($membership) => $membership->user !== null)
                ->map(fn ($membership) => [
                    'id' => $membership->user_id,
                    'display_name' => $membership->user->display_name,
                ])
                ->sortBy('display_name')
                ->values()),
            'max_people' => (int) $this->max_people,
            'required_staff_count' => (int) $this->required_staff_count,
            'is_bookable' => (bool) $this->is_bookable,
            'status' => $this->status,
            'price_minor' => $this->when(isset($this->price), fn () => (int) $this->price),
            'currency' => $this->when(isset($this->currency), fn () => $this->currency),
        ];
    }
}
