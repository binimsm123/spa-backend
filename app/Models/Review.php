<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    use HasUlid;

    protected $fillable = [
        'booking_id',
        'user_id',
        'business_id',
        'service_id',
        'rating',
        'tag',
        'comments',
        'is_hidden',
        'hidden_at',
        'hidden_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_hidden' => 'boolean',
            'hidden_at' => 'datetime',
        ];
    }

    public static function updateBusinessRating(Business $business): void
    {
        $rating = static::query()
            ->where('business_id', $business->getKey())
            ->where('is_hidden', false)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as total')
            ->first();

        $business->forceFill([
            'rating_average' => round((float) $rating->avg_rating, 2),
            'rating_count' => (int) $rating->total,
        ])->save();
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
