<?php

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Review;
use App\Models\RewardConfiguration;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessOwnerIdentity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

it('lets admins update business details and upload KYC documents', function (): void {
    Storage::fake('local');
    $admin = actingAsSuperadmin();
    [$business] = createBusinessWithService();
    $business->forceFill(['is_verified' => false, 'status' => 'pending'])->save();

    $this->actingAs($admin, 'sanctum')
        ->post("/api/v1/admin/businesses/{$business->getKey()}", [
            '_method' => 'PATCH',
            'name' => 'Updated Test Spa',
            'about' => 'Updated description',
            'phone_number' => '+9779800000000',
            'vat_pan_document' => UploadedFile::fake()->create('pan.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Test Spa');

    $business->refresh();
    expect($business->about)->toBe('Updated description')
        ->and($business->phone_number)->toBe('+9779800000000')
        ->and($business->kyc_documents['vat_pan_document'])->toBeString();
    Storage::disk('local')->assertExists($business->kyc_documents['vat_pan_document']);
    expect(AuditLog::query()->where('action', 'business.updated')->exists())->toBeTrue();
});

it('creates a business with private owner images and updates its hero image after verification', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    actingAsSuperadmin();
    $owner = User::factory()->create(['is_active' => true]);
    $owner->forceFill(['kyc_document' => ['pan' => 'user-kyc/existing-pan.pdf']])->save();

    $uploads = [];
    foreach (Business::KYC_DOCUMENT_TYPES as $type) {
        $uploads[$type] = UploadedFile::fake()->create($type.'.pdf', 10, 'application/pdf');
    }
    foreach (array_keys(BusinessOwnerIdentity::DOCUMENT_TYPES) as $type) {
        $uploads[$type] = UploadedFile::fake()->image($type.'.png');
    }

    $response = $this->post('/api/v1/admin/businesses', [
        'name' => 'New Business',
        'owner_mobile' => $owner->mobile,
        'phone_number' => '+9779800000000',
        'locations' => [[
            'address' => 'Test Street',
            'city' => 'Kathmandu',
            'latitude' => 27.7,
            'longitude' => 85.3,
            'service_availability' => 'on_site',
        ]],
        'hero_image' => UploadedFile::fake()->image('hero.jpg'),
        ...$uploads,
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonCount(7, 'data.kyc.documents')
        ->assertJsonMissingPath('data.kyc_documents');

    $business = Business::query()->findOrFail($response->json('data.id'));
    $heroPath = $business->hero_image_path;
    Storage::disk('public')->assertExists($heroPath);
    $this->assertDatabaseHas('business_users', [
        'business_id' => $business->id,
        'user_id' => $owner->id,
        'role' => 'owner',
    ]);

    $endpoint = '/api/v1/admin/businesses/'.$business->id;
    expect($owner->refresh()->kyc_document['pan'])->toBe('user-kyc/existing-pan.pdf');
    expect($business->kyc_documents)->toHaveCount(4);
    $this->getJson($endpoint)->assertOk()
        ->assertJsonPath('data.can_upload_owner_identity', true)
        ->assertJsonCount(7, 'data.kyc.documents');
    foreach (BusinessOwnerIdentity::DOCUMENT_TYPES as $type => $key) {
        $path = $owner->kyc_document[$key];
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->get($endpoint.'/documents/'.$type)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    $replace = fn (array $files) => $this->post($endpoint, ['_method' => 'PATCH', ...$files], ['Accept' => 'application/json']);
    $oldFront = $owner->kyc_document['citizenship_front'];
    $replace(['owner_identity_front' => UploadedFile::fake()->image('front-replacement.png')])->assertOk();
    Storage::disk('local')->assertMissing($oldFront);
    Storage::disk('local')->assertExists($owner->refresh()->kyc_document['citizenship_front']);
    expect($owner->kyc_document['pan'])->toBe('user-kyc/existing-pan.pdf');

    $business->forceFill(['is_verified' => true])->save();
    $oldNid = $owner->kyc_document['nid'];
    $oldVat = $business->kyc_documents['vat_pan_document'];
    $replace([
        'nid_front' => UploadedFile::fake()->image('nid.png'),
        'vat_pan_document' => UploadedFile::fake()->image('vat.png'),
    ])->assertOk();
    Storage::disk('local')->assertMissing([$oldNid, $oldVat]);
    Storage::disk('local')->assertExists([
        $owner->refresh()->kyc_document['nid'],
        $business->refresh()->kyc_documents['vat_pan_document'],
    ]);
    $this->get($endpoint.'/documents/nid_front')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get($endpoint.'/documents/vat_pan_document')->assertOk()->assertHeader('Content-Type', 'image/png');
    $replace(['hero_image' => UploadedFile::fake()->image('replacement.jpg')])->assertOk();
    Storage::disk('public')->assertExists($business->refresh()->hero_image_path);
    Storage::disk('public')->assertMissing($heroPath);
});

it('lists the owner email and prefers the business phone number', function (): void {
    actingAsSuperadmin();
    [$business] = createBusinessWithService();
    $owner = User::factory()->create();
    $business->members()->attach($owner->id, ['role' => 'owner', 'is_active' => true]);
    $business->update(['phone_number' => '+9779800000000']);

    $this->getJson('/api/v1/admin/businesses')->assertOk()
        ->assertJsonPath('data.items.0.contact_email', $owner->email)
        ->assertJsonPath('data.items.0.contact_number', '+9779800000000');

    $business->update(['phone_number' => null]);
    $this->getJson('/api/v1/admin/businesses')->assertOk()
        ->assertJsonPath('data.items.0.contact_number', $owner->mobile);
});

it('flags listed businesses when any of the eight uploads is missing', function (): void {
    actingAsSuperadmin();
    [$business] = createBusinessWithService();
    $owner = User::factory()->create();
    $business->members()->attach($owner->id, ['role' => 'owner', 'is_active' => true]);
    $businessDocuments = array_fill_keys(Business::KYC_DOCUMENT_TYPES, 'business-kyc/document.pdf');
    $ownerDocuments = array_fill_keys(array_values(BusinessOwnerIdentity::DOCUMENT_TYPES), 'user-kyc/document.png');
    $heroPath = 'business-images/hero.png';

    $business->forceFill(['is_verified' => false])->save();
    $business->forceFill(['kyc_documents' => $businessDocuments, 'hero_image_path' => $heroPath])->save();
    $owner->forceFill(['kyc_document' => $ownerDocuments])->save();

    $list = fn () => $this->getJson('/api/v1/admin/businesses')->assertOk();
    $list()->assertJsonPath('data.items.0.documents_missing', false)
        ->assertJsonMissingPath('data.items.0.kyc_documents')
        ->assertJsonMissingPath('data.items.0.active_owners');

    $business->forceFill(['hero_image_path' => null])->save();
    $list()->assertJsonPath('data.items.0.documents_missing', true);
    $business->forceFill(['hero_image_path' => $heroPath])->save();

    foreach (array_keys($businessDocuments) as $key) {
        $business->forceFill(['kyc_documents' => array_diff_key($businessDocuments, [$key => true])])->save();
        $list()->assertJsonPath('data.items.0.documents_missing', true);
    }
    $business->forceFill(['kyc_documents' => $businessDocuments])->save();

    foreach (array_keys($ownerDocuments) as $key) {
        $owner->forceFill(['kyc_document' => array_diff_key($ownerDocuments, [$key => true])])->save();
        $list()->assertJsonPath('data.items.0.documents_missing', true);
    }
});

it('blocks non-admin users from admin routes', function (): void {
    [$customer] = actingAsCustomer();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/v1/admin/dashboard')
        ->assertStatus(403);
});

it('blocks unauthenticated access to admin routes', function (): void {
    $this->getJson('/api/v1/admin/dashboard')->assertStatus(401);
});

it('shows platform overview to a superadmin', function (): void {
    actingAsSuperadmin();

    createBusinessWithService();

    $this->getJson('/api/v1/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['businesses', 'customers', 'bookings', 'payments', 'offers', 'rewards']]);
});

it('lists only platform admins in the admin user directory', function (): void {
    $admin = actingAsSuperadmin();
    foreach (['owner', 'manager', 'staff', 'customer'] as $role) {
        User::factory()->create()->assignRole($role);
    }
    User::factory()->create();

    $this->getJson('/api/v1/admin/admin-users')
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.id', $admin->getKey());
});

it('soft deletes another platform admin and revokes their sessions', function (): void {
    $target = actingAsSuperadmin();
    $target->createToken('existing session');
    $actor = actingAsSuperadmin();

    $this->deleteJson('/api/v1/admin/admin-users/'.$target->id)->assertOk();

    $this->assertSoftDeleted($target);
    expect($target->tokens()->exists())->toBeFalse();
    $this->assertDatabaseHas('audit_logs', [
        'actor_user_id' => $actor->id,
        'target_id' => $target->id,
        'action' => 'user.deleted',
    ]);
    $this->getJson('/api/v1/admin/admin-users')->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.id', $actor->id);
});

it('rejects deleting the signed-in admin, a non-admin target, or the last active admin', function (): void {
    $admin = actingAsSuperadmin();
    $this->deleteJson('/api/v1/admin/admin-users/'.$admin->id)->assertConflict();

    $operator = User::factory()->create();
    $this->deleteJson('/api/v1/admin/admin-users/'.$operator->id)->assertNotFound();

    $operator->givePermissionTo('admin.dashboard.view', 'admin.users.manage');
    $this->actingAs($operator, 'sanctum')->deleteJson('/api/v1/admin/admin-users/'.$admin->id)
        ->assertForbidden();
    $this->assertNotSoftDeleted($admin);
});

it('lists users and disables an account with audit trail', function (): void {
    $admin = actingAsSuperadmin();
    [$customer] = actingAsCustomer();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/admin/users?q='.urlencode($customer->display_name))
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/admin/users/{$customer->getKey()}/status", [
            'is_active' => false,
            'reason' => 'Test suspension',
        ])->assertOk();

    expect($customer->refresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'user.disabled')->exists())->toBeTrue();
});

it('allows only business managers to soft delete businesses', function (): void {
    [$business] = createBusinessWithService();
    $endpoint = '/api/v1/admin/businesses/'.$business->id;

    $this->deleteJson($endpoint)->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'sanctum')->deleteJson($endpoint)->assertForbidden();

    $admin = actingAsSuperadmin();
    $this->deleteJson($endpoint)->assertOk();

    $this->assertSoftDeleted($business);
    $this->assertDatabaseHas('audit_logs', [
        'actor_user_id' => $admin->id,
        'action' => 'business.deleted',
        'target_type' => 'business',
        'target_id' => $business->id,
    ]);
    $this->getJson($endpoint)->assertNotFound();
});

it('verifies and suspends businesses with audit trail', function (): void {
    $admin = actingAsSuperadmin();
    [$business] = createBusinessWithService();

    $business->forceFill(['is_verified' => false, 'status' => 'pending'])->save();

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/admin/businesses/{$business->getKey()}/state", ['action' => 'reject', 'reason' => 'Missing documentation'])
        ->assertOk();
    $this->getJson('/api/v1/admin/businesses?status=rejected')->assertOk()
        ->assertJsonPath('data.items.0.id', $business->getKey())
        ->assertJsonPath('data.items.0.is_rejected', true)
        ->assertJsonPath('data.items.0.rejection_reason', 'Missing documentation');

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/admin/businesses/{$business->getKey()}/state", ['action' => 'verify'])
        ->assertOk();

    expect($business->refresh()->is_verified)->toBeTrue()->and($business->status)->toBe('active');

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/admin/businesses/{$business->getKey()}/state", ['action' => 'suspend', 'reason' => 'Policy violation'])
        ->assertOk();

    expect($business->refresh()->status)->toBe('suspended')
        ->and(AuditLog::query()->where('action', 'business.suspend')->exists())->toBeTrue();

    $this->getJson('/api/v1/admin/businesses?status=suspended')->assertOk()
        ->assertJsonPath('data.items.0.suspension_reason', 'Policy violation');

    $this->patchJson("/api/v1/admin/businesses/{$business->getKey()}/state", ['action' => 'reactivate'])->assertOk();
    $this->getJson('/api/v1/admin/businesses?status=active')->assertOk()
        ->assertJsonPath('data.items.0.suspension_reason', null);
});

it('creates platform-sponsored offers as admin', function (): void {
    $admin = actingAsSuperadmin();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/v1/admin/offers', [
            'code' => 'PLATFORM10',
            'title' => 'Platform 10% off',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'starts_at' => now()->subDay()->toIso8601String(),
            'expires_at' => now()->addWeek()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('data.code', 'PLATFORM10');

    expect(Offer::query()->where('code', 'PLATFORM10')->first()->is_platform_sponsored)->toBeTrue();
});

it('moderates reviews by hiding and restoring', function (): void {
    $admin = actingAsSuperadmin();
    [$customer] = actingAsCustomer();

    [$business, $service] = createBusinessWithService();

    $booking = Booking::query()->create([
        'user_id' => $customer->getKey(),
        'business_id' => $business->getKey(),
        'appointment_date' => now()->toDateString(),
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'status' => 'completed',
        'completed_at' => now(),
        'subtotal_minor' => 100000,
        'total_minor' => 100000,
        'currency' => 'NPR',
    ]);

    [$otherBusiness] = createBusinessWithService();
    $staff = User::factory()->create(['display_name' => 'Assigned Therapist']);
    $booking->assignedStaffMembers()->attach($staff);
    $booking->items()->create([
        'service_id' => $service->getKey(),
        'service_name_snapshot' => 'Original Massage',
        'duration_minutes_snapshot' => 60,
        'unit_price_minor' => 100000,
        'currency' => 'NPR',
        'quantity' => 1,
    ]);

    $review = Review::query()->create([
        'booking_id' => $booking->getKey(),
        'user_id' => $customer->getKey(),
        'business_id' => $business->getKey(),
        'service_id' => $service->getKey(),
        'rating' => 2,
        'comments' => 'Meh',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/v1/admin/reviews?business_id={$business->getKey()}")
        ->assertOk()
        ->assertJsonPath('data.items.0.service_date', $booking->appointment_date->toDateString())
        ->assertJsonPath('data.items.0.booked_service.name', 'Original Massage')
        ->assertJsonPath('data.items.0.booked_service.service_prices.0.duration_minutes', 60)
        ->assertJsonPath('data.items.0.staff.0.display_name', 'Assigned Therapist');

    $this->getJson("/api/v1/admin/reviews?business_id={$otherBusiness->getKey()}")
        ->assertOk()
        ->assertJsonCount(0, 'data.items');

    $this->postJson("/api/v1/admin/reviews/{$review->getKey()}/hide", ['reason' => 'Spam content'])
        ->assertOk();

    expect($review->refresh()->is_hidden)->toBeTrue()
        ->and($business->refresh()->rating_count)->toBe(0);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/v1/bookings/{$booking->getKey()}/completion")
        ->assertOk()
        ->assertJsonPath('data.has_review', true)
        ->assertJsonPath('data.review', null);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/v1/admin/reviews/{$review->getKey()}/restore")
        ->assertOk();

    expect($review->refresh()->is_hidden)->toBeFalse()
        ->and($business->refresh()->rating_count)->toBe(1);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/v1/bookings/{$booking->getKey()}/completion")
        ->assertOk()
        ->assertJsonPath('data.review.comments', 'Meh');
});

it('creates a new reward configuration without overwriting history', function (): void {
    $admin = actingAsSuperadmin();

    RewardConfiguration::query()->create(['points_per_rupee' => 1, 'basis' => 'subtotal', 'is_active' => true]);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/v1/admin/rewards/configurations', [
            'points_per_rupee' => 2,
            'basis' => 'post_discount',
        ])->assertCreated();

    $configs = RewardConfiguration::query()->orderBy('created_at')->get();

    expect($configs)->toHaveCount(2)
        ->and($configs->first()->is_active)->toBeFalse() // old config deactivated, not overwritten
        ->and($configs->last()->points_per_rupee)->toBe('2.0000');
});

it('makes controlled reward adjustments with a mandatory reason', function (): void {
    $admin = actingAsSuperadmin();
    [$customer] = actingAsCustomer();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/v1/admin/users/{$customer->getKey()}/rewards/adjust", [
            'points' => 250,
            'reason' => 'Goodwill compensation for service issue',
        ])->assertOk();

    expect($customer->refresh()->reward_points)->toBe(250);

    // Missing reason is rejected.
    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/v1/admin/users/{$customer->getKey()}/rewards/adjust", ['points' => 100])
        ->assertStatus(422);
});

it('returns audit logs with actor details', function (): void {
    $admin = actingAsSuperadmin();

    AuditLogger::record($admin, 'test.action', 'test', '123', null, null, 'because');

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/admin/audit-logs?action=test.action')
        ->assertOk()
        ->assertJsonPath('success', true);
});

it('filters catalog services by business and category together', function (): void {
    actingAsSuperadmin();
    [$business, $matching] = createBusinessWithService();
    [, $otherBusinessService] = createBusinessWithService();
    $category = Category::query()->create(['name' => 'Catalog test category', 'slug' => 'catalog-test-category']);
    $matching->update(['category_id' => $category->id]);
    $otherBusinessService->update(['category_id' => $category->id]);
    $matching->replicate(['category_id', 'slug'])->forceFill(['slug' => 'uncategorized-service'])->save();

    $this->getJson('/api/v1/admin/services?category_id='.$category->id)->assertOk()
        ->assertJsonCount(2, 'data.items');
    $this->getJson('/api/v1/admin/services?business_id='.$business->id.'&category_id='.$category->id)->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.id', $matching->id)
        ->assertJsonPath('data.items.0.business.name', $business->name)
        ->assertJsonPath('data.items.0.category.name', $category->name);

    $this->getJson('/api/v1/admin/catalog/businesses')->assertOk()
        ->assertJsonCount(2, 'data.items');
});

it('soft deletes catalog services while retaining photos and prices', function (): void {
    Storage::fake('public');
    actingAsSuperadmin();
    [$business, $service, $price] = createBusinessWithService();
    $photo = $service->photos()->create(['path' => 'service.png', 'position' => 0]);
    Storage::disk('public')->put($photo->path, 'existing file');

    $list = '/api/v1/admin/services?business_id='.$business->id;
    $this->getJson($list)->assertOk()
        ->assertJsonPath('data.items.0.business_id', $business->id)
        ->assertJsonPath('data.items.0.photos.0.id', $photo->id);
    $this->deleteJson('/api/v1/admin/services/'.$service->id)->assertOk();

    $this->assertSoftDeleted($service);
    $this->assertModelExists($photo);
    $this->assertModelExists($price);
    Storage::disk('public')->assertExists($photo->path);
    $this->getJson($list)->assertOk()->assertJsonCount(0, 'data.items');
});

it('includes current service prices in admin service lists and updates', function (): void {
    actingAsSuperadmin();
    [$business, $service] = createBusinessWithService();

    $this->getJson('/api/v1/admin/services?business_id='.$business->getKey())->assertOk()
        ->assertJsonPath('data.items.0.service_prices.0.duration', '01:00')
        ->assertJsonPath('data.items.0.service_prices.0.price_minor', 500000)
        ->assertJsonMissingPath('data.items.0.duration_minutes');

    $this->patchJson('/api/v1/admin/services/'.$service->getKey(), ['is_bookable' => false])->assertOk()
        ->assertJsonPath('data.service_prices.0.duration', '01:00')
        ->assertJsonMissingPath('data.duration_minutes');
    $this->assertDatabaseHas('services', ['id' => $service->getKey(), 'is_bookable' => false]);
});

it('lets admins replace a customer photo without updating other profile fields', function (): void {
    Storage::fake('public');
    [$customer] = actingAsCustomer();
    $admin = actingAsSuperadmin();
    $url = "/api/v1/admin/customers/{$customer->getKey()}/avatar";
    $name = $customer->display_name;

    $this->actingAs($customer, 'sanctum')->putJson($url)->assertForbidden();
    $this->actingAs($admin, 'sanctum')->putJson($url)->assertUnprocessable();

    $response = $this->post($url, [
        '_method' => 'PUT',
        'avatar' => UploadedFile::fake()->image('profile.png'),
        'display_name' => 'Ignored name',
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.display_name', $name);

    $customer->refresh();
    Storage::disk('public')->assertExists($customer->image);
    $response->assertJsonPath('data.avatar_url', url('storage/'.$customer->image));
    $this->getJson("/api/v1/admin/users/{$customer->getKey()}")->assertOk()
        ->assertJsonPath('data.avatar_url', url('storage/'.$customer->image));
});

it('creates and provisions a restricted admin role and applies permission changes', function (): void {
    $superadmin = actingAsSuperadmin();

    $role = $this->postJson('/api/v1/admin/roles', [
        'name' => 'booking-desk',
        'permissions' => ['admin.bookings.manage'],
    ])->assertCreated()->assertJsonPath('data.name', 'platform-booking-desk')->json('data');

    $this->getJson('/api/v1/admin/roles')->assertOk()
        ->assertJsonPath('data.roles.0.id', $role['id']);

    $accountId = $this->postJson('/api/v1/admin/admin-users', [
        'display_name' => 'Booking desk',
        'email' => 'booking-desk@example.test',
        'mobile_number' => '9812345678',
        'password' => 'BookingDesk2026!',
        'roles' => [$role['name']],
    ])->assertCreated()->assertJsonPath('data.roles', [$role['name']])->json('data.id');

    $this->getJson('/api/v1/admin/admin-users?q=booking-desk')->assertOk()->assertJsonPath('data.items.0.id', $accountId);
    $account = User::findOrFail($accountId);
    $this->actingAs($account, 'sanctum');
    $this->getJson('/api/v1/users/me')->assertOk()
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.admin_permissions', [
            'admin.bookings.manage',
            'admin.dashboard.view',
        ]);
    $this->getJson('/api/v1/admin/bookings')->assertOk();
    $this->getJson('/api/v1/admin/payments')->assertForbidden();
    $this->getJson('/api/v1/admin/roles')->assertForbidden();
    $this->getJson('/api/v1/admin/dashboard')->assertOk()
        ->assertJsonStructure(['data' => ['bookings']])
        ->assertJsonMissingPath('data.payments')
        ->assertJsonMissingPath('data.customers');

    $this->actingAs($superadmin, 'sanctum')->patchJson('/api/v1/admin/roles/'.$role['id'], [
        'permissions' => ['admin.payments.manage'],
    ])->assertOk()->assertJsonPath('data.permissions', ['admin.payments.manage']);

    $this->actingAs($account->fresh(), 'sanctum');
    $this->getJson('/api/v1/admin/bookings')->assertForbidden();
    $this->getJson('/api/v1/admin/payments')->assertOk();
});

it('limits role assignment to superadmins and preserves other account roles', function (): void {
    $superadmin = actingAsSuperadmin();
    $operator = User::factory()->create();
    $operator->givePermissionTo('admin.dashboard.view', 'admin.users.manage');
    $customer = User::factory()->create()->assignRole('customer');

    $this->postJson('/api/v1/admin/roles', [
        'name' => 'customer-support',
        'permissions' => ['admin.users.manage'],
    ])->assertCreated();

    $payload = ['roles' => ['platform-customer-support']];
    $url = '/api/v1/admin/users/'.$customer->id.'/roles';
    $this->actingAs($operator, 'sanctum')->patchJson($url, $payload)->assertForbidden();

    $this->actingAs($superadmin, 'sanctum');
    $this->patchJson($url, $payload)->assertOk()->assertJsonPath('data.roles.1', 'platform-customer-support');
    expect($customer->fresh()->hasRole('customer'))->toBeTrue();
    $this->patchJson('/api/v1/admin/users/'.$superadmin->id.'/roles', $payload)->assertForbidden();
    $this->patchJson($url, ['roles' => []])->assertOk()->assertJsonPath('data.roles', ['customer']);
    $this->actingAs($customer->fresh(), 'sanctum')->getJson('/api/v1/admin/customers')->assertForbidden();
});

it('keeps unrelated menu permissions separate', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo('admin.dashboard.view', 'admin.offers.manage', 'admin.banners.manage', 'admin.announcements.send');
    [$business] = createBusinessWithService();
    $this->actingAs($operator, 'sanctum');

    $this->getJson('/api/v1/admin/offers/businesses')->assertOk();
    $this->getJson('/api/v1/admin/offers/businesses/'.$business->id.'/services')->assertOk();
    $this->getJson('/api/v1/admin/businesses')->assertForbidden();
    $this->getJson('/api/v1/admin/home-banners')->assertOk();
    $this->getJson('/api/v1/admin/categories')->assertForbidden();
    $this->getJson('/api/v1/admin/notifications')->assertForbidden();
    $this->postJson('/api/v1/admin/announcements', ['title' => 'Notice', 'body' => 'Test announcement'])->assertCreated();
});

it('requires extra permission to verify a business', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo('admin.dashboard.view', 'admin.businesses.manage');
    [$business] = createBusinessWithService();
    $business->forceFill(['status' => 'pending', 'is_verified' => false])->save();

    $this->actingAs($operator, 'sanctum')->patchJson('/api/v1/admin/businesses/'.$business->id.'/state', [
        'action' => 'verify',
    ])->assertForbidden();
    expect($business->fresh()->is_verified)->toBeFalse();
});

it('preserves existing catalog and notification access during the menu permission migration', function (): void {
    $migration = require database_path('migrations/2026_12_15_120720_add_admin_menu_permissions.php');
    $migration->down();

    $catalogRole = Role::create(['name' => 'platform-catalog', 'guard_name' => User::PERMISSION_GUARD]);
    $catalogRole->givePermissionTo('admin.catalog.manage');
    $operator = User::factory()->create()->assignRole($catalogRole);
    $operator->givePermissionTo('admin.notifications.manage');

    $migration->up();

    $operator = $operator->fresh();
    expect($operator->can('admin.banners.manage'))->toBeTrue()
        ->and($operator->hasDirectPermission('admin.announcements.send'))->toBeTrue();
});
