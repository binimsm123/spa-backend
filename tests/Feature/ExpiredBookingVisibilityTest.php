<?php

use App\Models\BookingRequest;
use Illuminate\Support\Str;

it('shares expired visibility between admin and business lists and supports restoring records', function (): void {
    [$business, $service, $price] = createBusinessWithService();
    $booking = automaticBooking($business, null, status: 'expired');
    $request = BookingRequest::query()->create([
        'user_id' => $booking->user_id,
        'business_id' => $business->id,
        'service_id' => $service->id,
        'service_price_id' => $price->id,
        'requested_date' => '2026-11-14',
        'timezone' => $business->timezone,
        'status' => 'expired',
        'idempotency_key' => Str::ulid()->toBase32(),
        'expires_at' => now()->subDay(),
    ]);
    $confirmed = automaticBooking($business, null);
    [$otherBusiness] = createBusinessWithService();
    $owner = bookingApprover($business);
    $otherOwner = bookingApprover($otherBusiness);
    $admin = actingAsSuperadmin();

    foreach (['bookings' => $booking->id, 'bookings/requests' => $request->id] as $path => $id) {
        $adminList = "/api/v1/admin/{$path}";
        $businessList = "/api/v1/business/{$business->id}/{$path}";
        $this->actingAs($otherOwner, 'sanctum')
            ->patchJson("/api/v1/business/{$otherBusiness->id}/{$path}/{$id}/visibility", ['is_hidden' => true])
            ->assertNotFound();
        $this->actingAs($owner, 'sanctum')
            ->patchJson("{$businessList}/{$id}/visibility", ['is_hidden' => true])->assertOk();
        $this->getJson("{$businessList}?status=expired")->assertOk()->assertJsonPath('data.items', []);
        $this->actingAs($admin, 'sanctum')->getJson("{$adminList}?status=expired")->assertOk()->assertJsonPath('data.items', []);
        $this->getJson("{$adminList}?hidden=1")->assertOk()->assertJsonPath('data.items.0.id', $id);
        $this->patchJson("{$adminList}/{$id}/visibility", ['is_hidden' => false])->assertOk();
        $this->getJson("{$adminList}?status=expired")->assertOk()->assertJsonPath('data.items.0.id', $id);
    }

    $this->patchJson("/api/v1/admin/bookings/{$confirmed->id}/visibility", ['is_hidden' => true])->assertConflict();
});
