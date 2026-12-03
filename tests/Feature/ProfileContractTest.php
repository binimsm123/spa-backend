<?php

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('matches the collection contract for the current profile', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/users/me')
        ->assertOk()
        ->assertJsonPath('message', 'Profile loaded.')
        ->assertJsonStructure(['data' => [
            'id', 'display_name', 'email', 'mobile_number',
            'mobile_verified', 'avatar_url', 'updated_at',
        ]]);
});

it('persists profile edits and reports duplicate email addresses as validation errors', function (): void {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $other = User::factory()->create();
    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me', ['email' => $other->email])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->patchJson('/api/v1/users/me', ['display_name' => 'Updated name', 'email' => 'updated@example.com'])
        ->assertOk()->assertJsonPath('data.display_name', 'Updated name')->assertJsonPath('data.email', 'updated@example.com');
    expect($user->refresh()->email_verified_at)->toBeNull();

    $this->getJson('/api/v1/users/me')->assertOk()->assertJsonPath('data.display_name', 'Updated name')
        ->assertJsonPath('data.email', 'updated@example.com')->assertJsonPath('data.mobile_number', $user->mobile);
    $this->patchJson('/api/v1/users/me', ['email' => null])->assertOk()->assertJsonPath('data.email', null);
});

it('persists a multipart avatar and text edits through the profile patch route', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum')->post('/api/v1/users/me', [
        '_method' => 'PATCH',
        'display_name' => 'Profile name',
        'email' => '',
        'avatar' => UploadedFile::fake()->image('profile.png'),
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.display_name', 'Profile name')
        ->assertJsonPath('data.email', null);

    $path = $user->refresh()->image;
    expect($path)->toStartWith('avatars/');
    Storage::disk('public')->assertExists($path);
    $this->getJson('/api/v1/users/me')->assertOk()->assertJsonPath('data.avatar_url', url('storage/'.$path));
});

it('preserves the saved profile when avatar storage fails', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFileAs')->once()->andReturn(false);
    Storage::shouldReceive('disk')->once()->with('public')->andReturn($disk);
    $user = User::factory()->create(['display_name' => 'Saved name', 'image' => 'avatars/current.png']);

    $this->actingAs($user, 'sanctum')->post('/api/v1/users/me', [
        '_method' => 'PATCH',
        'display_name' => 'Unsaved name',
        'avatar' => UploadedFile::fake()->image('profile.png'),
    ], ['Accept' => 'application/json'])->assertServerError();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'display_name' => 'Saved name', 'image' => 'avatars/current.png']);
});

it('stores address fields directly on the current user profile', function (): void {
    $user = User::factory()->create();
    $payload = [
        'address' => 'Street 12, Kamalpokhari',
        'city' => 'Kathmandu',
        'latitude' => 27.7087,
        'longitude' => 85.3222,
    ];

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me', $payload)
        ->assertOk()->assertJsonPath('message', 'Profile updated.')
        ->assertJsonPath('data.address', 'Street 12, Kamalpokhari')
        ->assertJsonPath('data.city', 'Kathmandu')
        ->assertJsonPath('data.latitude', 27.7087)
        ->assertJsonPath('data.longitude', 85.3222);
    $this->assertDatabaseHas('users', ['id' => $user->getKey(), ...$payload]);

    $this->getJson('/api/v1/users/me')->assertOk()->assertJsonPath('data.address', 'Street 12, Kamalpokhari')
        ->assertJsonMissingPath('data.selected_location_id');
    $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('data.user.address', 'Street 12, Kamalpokhari')
        ->assertJsonPath('data.user.latitude', 27.7087);
});

it('rejects invalid address fields without updating the user profile', function (): void {
    $user = User::factory()->create(['address' => 'Existing address']);

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me', [
        'address' => str_repeat('a', 256), 'city' => str_repeat('a', 121), 'latitude' => 91, 'longitude' => -181,
    ])->assertUnprocessable()->assertJsonValidationErrors(['address', 'city', 'latitude', 'longitude']);
    $this->assertDatabaseHas('users', ['id' => $user->getKey(), 'address' => 'Existing address']);
});

it('clears address fields when the user submits null values', function (): void {
    $user = User::factory()->create(['address' => 'Street 12', 'city' => 'Kathmandu', 'latitude' => 27.7, 'longitude' => 85.3]);

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me', [
        'address' => null, 'city' => null, 'latitude' => null, 'longitude' => null,
    ])->assertOk()->assertJsonPath('data.address', null)->assertJsonPath('data.latitude', null);
    $this->assertDatabaseHas('users', ['id' => $user->getKey(), 'address' => null, 'city' => null, 'latitude' => null, 'longitude' => null]);
});

it('updates only the authenticated users address through the location endpoint', function (): void {
    $user = User::factory()->create(['display_name' => 'Original name']);
    $other = User::factory()->create(['address' => 'Other address']);
    $payload = ['address' => 'Street 12', 'city' => 'Kathmandu', 'latitude' => 27.7087, 'longitude' => 85.3222];

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me/location', [
        ...$payload, 'user_id' => $other->getKey(), 'display_name' => 'Changed name',
    ])->assertOk()->assertJsonPath('message', 'Address updated.')
        ->assertJsonPath('data.address', 'Street 12')->assertJsonPath('data.city', 'Kathmandu')
        ->assertJsonPath('data.latitude', 27.7087)->assertJsonPath('data.longitude', 85.3222);

    $this->assertDatabaseHas('users', ['id' => $user->getKey(), 'display_name' => 'Original name', ...$payload]);
    $this->assertDatabaseHas('users', ['id' => $other->getKey(), 'address' => 'Other address']);
});

it('preserves omitted address fields and clears fields submitted as null', function (): void {
    $user = User::factory()->create(['address' => 'Street 12', 'city' => 'Kathmandu', 'latitude' => 27.7, 'longitude' => 85.3]);

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me/location', ['address' => null, 'city' => 'Lalitpur'])
        ->assertOk()->assertJsonPath('data.address', null)->assertJsonPath('data.city', 'Lalitpur')
        ->assertJsonPath('data.latitude', 27.7)->assertJsonPath('data.longitude', 85.3);

    $this->assertDatabaseHas('users', ['id' => $user->getKey(), 'address' => null, 'city' => 'Lalitpur', 'latitude' => 27.7, 'longitude' => 85.3]);
});

it('rejects invalid address updates with 422 without changing the current user', function (): void {
    $user = User::factory()->create(['address' => 'Existing address', 'city' => 'Kathmandu', 'latitude' => 27.7, 'longitude' => 85.3]);

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/users/me/location', [
        'address' => str_repeat('a', 256), 'city' => str_repeat('a', 121), 'latitude' => 91, 'longitude' => -181,
    ])->assertUnprocessable()->assertJsonValidationErrors(['address', 'city', 'latitude', 'longitude']);

    $this->assertDatabaseHas('users', ['id' => $user->getKey(), 'address' => 'Existing address', 'city' => 'Kathmandu', 'latitude' => 27.7, 'longitude' => 85.3]);
});

it('requires authentication to update the users address', function (): void {
    $this->patchJson('/api/v1/users/me/location', ['address' => 'Street 12'])->assertUnauthorized();
});

it('soft deletes the authenticated customer and revokes their sessions', function (): void {
    [$customer, $tokens] = registerCustomer();
    $otherUser = User::factory()->create();

    $this->withToken($tokens['access_token'])
        ->deleteJson('/api/v1/users/me', ['user_id' => $otherUser->id])
        ->assertOk()
        ->assertJsonPath('message', 'Profile deleted.');

    $this->assertSoftDeleted($customer);
    $this->assertNotSoftDeleted($otherUser);
    expect($customer->tokens()->exists())->toBeFalse();

    auth()->forgetGuards();
    $this->getJson('/api/v1/users/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
});

it('requires authentication to delete a profile', function (): void {
    $this->deleteJson('/api/v1/users/me')->assertUnauthorized();
});

it('protects accounts with an admin role from customer self-deletion', function (): void {
    $admin = actingAsSuperadmin();
    $admin->assignRole('customer');

    $this->deleteJson('/api/v1/users/me')->assertForbidden();

    $this->assertNotSoftDeleted($admin);
});
