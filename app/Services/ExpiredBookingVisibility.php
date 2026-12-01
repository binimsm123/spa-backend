<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingRequest;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExpiredBookingVisibility
{
    public static function filter(Builder $query, Request $request): Builder
    {
        if ($query->getModel() instanceof BookingRequest) {
            $status = $request->query('status');
            if ($request->boolean('hidden') || $status === 'expired') {
                return $query->expiredOrStale()->where('is_hidden', $request->boolean('hidden'));
            }

            return $request->filled('status') ? $query : $query->where('is_hidden', false);
        }

        if ($request->boolean('hidden')) {
            return $query->where('status', 'expired')->where('is_hidden', true);
        }

        // Status-specific queues that cannot contain expired records do not need the visibility predicate.
        if ($request->filled('status') && $request->query('status') !== 'expired') {
            return $query;
        }

        return $query->where(fn (Builder $visible) => $visible
            ->where('is_hidden', false)
            ->orWhere('status', '!=', 'expired'));
    }

    public static function update(Request $request, Booking|BookingRequest $record): array
    {
        $hidden = (bool) $request->validate(['is_hidden' => ['required', 'boolean']])['is_hidden'];

        return DB::transaction(function () use ($request, $record, $hidden): array {
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $expired = $record instanceof BookingRequest ? $record->isExpiredOrStale() : $record->status->value === 'expired';
            abort_unless($expired, 409, 'Only expired records can be hidden or restored.');

            $previous = (bool) $record->is_hidden;
            if ($previous !== $hidden) {
                $record->forceFill(['is_hidden' => $hidden])->save();
                $type = $record instanceof Booking ? 'booking' : 'booking_request';
                AuditLogger::record($request->user(), $type.($hidden ? '.hidden' : '.restored'), $type, $record->getKey(), ['is_hidden' => $previous], ['is_hidden' => $hidden]);
            }

            return ['id' => $record->getKey(), 'is_hidden' => $hidden];
        });
    }
}
