<?php

namespace App\Models;

use App\Enums\BookingRequestStatus;
use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BookingRequest extends Model
{
    use HasUlid;

    protected $fillable = [
        'user_id',
        'business_id',
        'service_id',
        'service_price_id',
        'people_count',
        'requested_date',
        'requested_time',
        'timezone',
        'status',
        'idempotency_key',
        'expires_at',
        'accepted_at',
        'declined_at',
        'decline_reason',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => BookingRequestStatus::class,
            'requested_date' => 'date',
            'requested_time' => 'datetime:H:i',
            'people_count' => 'integer',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function scopeScheduledAfterToday(Builder $query): Builder
    {
        return $query->where('requested_date', '>', today()->toDateString())->where('expires_at', '>', now());
    }

    public function scopeExpiredOrStale(Builder $query): Builder
    {
        return $query->where(fn (Builder $expired) => $expired
            ->where('status', BookingRequestStatus::Expired->value)
            ->orWhere(fn (Builder $pending) => $pending
                ->where('status', BookingRequestStatus::Pending->value)
                ->where(fn (Builder $stale) => $stale
                    ->where('requested_date', '<', today()->toDateString())
                    ->orWhere('expires_at', '<=', now()))));
    }

    public function isExpiredOrStale(): bool
    {
        return $this->status === BookingRequestStatus::Expired
            || ($this->status === BookingRequestStatus::Pending
                && ($this->requested_date?->lt(today()) || $this->expires_at?->lte(now())));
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

    public function servicePrice(): BelongsTo
    {
        return $this->belongsTo(ServicePrice::class);
    }

    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }
}
