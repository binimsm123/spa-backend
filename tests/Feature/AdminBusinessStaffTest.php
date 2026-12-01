<?php

use App\Models\User;

it('lets a platform admin manage staff without a business membership', function (): void {
    [$business, $service] = createBusinessWithService();
    $admin = actingAsSuperadmin();
    $root = "/api/v1/admin/businesses/{$business->id}/staff";

    expect($admin->belongsToBusiness($business))->toBeFalse();

    $this->actingAs($admin, 'sanctum')->getJson($root)->assertOk()->assertJsonPath('data.items', []);
    $staffId = $this->postJson("{$root}/invite", [
        'name' => 'Test staff',
        'mobile_number' => '+9779823415601',
        'password' => 'LocalTest#1',
        'role' => 'staff',
    ])->assertCreated()->json('data.id');

    $this->patchJson("{$root}/{$staffId}", ['job_title' => 'Massage therapist'])
        ->assertOk()->assertJsonPath('data.job_title', 'Massage therapist');
    $this->putJson("{$root}/{$staffId}/services", ['service_ids' => [$service->id]])->assertOk();
    $this->getJson("{$root}/{$staffId}/services")->assertOk()->assertJsonPath('data.items.0.id', $service->id);
    $this->getJson("/api/v1/admin/businesses/{$business->id}")->assertOk()
        ->assertJsonPath('data.services.0.assigned_staff', [['id' => $staffId, 'display_name' => 'Test staff']]);
    $schedule = "{$root}/{$staffId}";
    $this->getJson("{$schedule}/hours")->assertOk()->assertJsonPath('data.hours', []);
    $hours = array_map(fn (int $day): array => [
        'weekday' => $day,
        'opens_at' => $day === 1 ? '09:00' : null,
        'closes_at' => $day === 1 ? '17:00' : null,
        'is_closed' => $day !== 1,
        'breaks' => $day === 1 ? [['name' => 'Lunch', 'starts_at' => '12:00', 'ends_at' => '13:00']] : [],
    ], range(0, 6));
    $this->putJson("{$schedule}/hours", ['hours' => $hours])->assertOk()->assertJsonCount(7, 'data.hours');
    $this->getJson("{$schedule}/breaks?weekday=1")->assertOk()
        ->assertJsonPath('data.breaks.0.name', 'Lunch');

    $leave = ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-01', 'starts_at' => '09:00', 'ends_at' => '10:00', 'reason' => null];
    $leaveId = $this->postJson("{$schedule}/leaves", ['leaves' => [$leave]])->assertCreated()
        ->assertJsonPath('data.items.0.is_full_day', false)->json('data.items.0.id');
    $this->patchJson("{$schedule}/leaves/{$leaveId}", ['starts_at' => null, 'ends_at' => null])
        ->assertOk()->assertJsonPath('data.is_full_day', true);
    $this->getJson("{$schedule}/leaves")->assertOk()->assertJsonPath('data.items.0.id', $leaveId);
    $this->deleteJson("{$schedule}/leaves/{$leaveId}")->assertOk();
    $this->getJson("{$schedule}/leaves")->assertOk()->assertJsonPath('data.items', []);

    $this->postJson("{$root}/{$staffId}/deactivate")->assertOk();
    $this->getJson($root)->assertOk()->assertJsonPath('data.items.0.is_active', false);

    $this->getJson("/api/v1/admin/businesses/{$business->id}")->assertOk()
        ->assertJsonPath('data.services.0.assigned_staff', []);

    [$otherBusiness] = createBusinessWithService();
    $this->getJson("/api/v1/admin/businesses/{$otherBusiness->id}/staff/{$staffId}/services")->assertNotFound();
});

it('requires admin business permission for the admin staff routes', function (): void {
    [$business] = createBusinessWithService();
    $owner = bookingApprover($business);

    $this->actingAs($owner, 'sanctum')->getJson("/api/v1/business/{$business->id}/staff")->assertOk();
    $this->getJson("/api/v1/admin/businesses/{$business->id}/staff")->assertForbidden();
    $this->postJson("/api/v1/admin/businesses/{$business->id}/staff/invite", [
        'mobile_number' => '+9779823415602',
        'role' => 'staff',
    ])->assertForbidden();

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson("/api/v1/business/{$business->id}/staff")->assertForbidden();
});
