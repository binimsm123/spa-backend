<?php

use App\Models\User;

it('lets a platform admin reset the linked owner password and revoke existing access', function (): void {
    [$business] = createBusinessWithService();
    $owner = bookingApprover($business);
    $owner->update(['mobile_verified_at' => now()]);
    $oldLogin = ['email' => $owner->email, 'password' => 'password'];
    $this->postJson('/api/v1/auth/login', $oldLogin)->assertOk();
    expect($owner->tokens()->count())->toBe(1);
    $url = "/api/v1/admin/businesses/{$business->id}";
    $payload = ['owner_id' => $owner->id, 'password' => 'NewOwner#42', 'password_confirmation' => 'NewOwner#42'];

    $this->actingAs($owner, 'sanctum')->postJson($url.'/owner-password', $payload)->assertForbidden();
    $admin = actingAsSuperadmin();
    $this->getJson($url)->assertOk()->assertJsonPath('data.password_reset_owner_id', $owner->id);
    $this->postJson($url.'/owner-password', [...$payload, 'owner_id' => User::factory()->create()->id])->assertConflict();
    $this->postJson($url.'/owner-password', [...$payload, 'password_confirmation' => 'Mismatch#42'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->postJson($url.'/owner-password', $payload)->assertOk()->assertJsonPath('success', true);

    expect($owner->tokens()->count())->toBe(0);
    $this->assertDatabaseMissing('refresh_tokens', ['user_id' => $owner->id, 'revoked_at' => null]);
    $this->assertDatabaseHas('audit_logs', [
        'actor_user_id' => $admin->id, 'action' => 'user.password_reset', 'target_id' => $owner->id,
    ]);
    $this->postJson('/api/v1/auth/login', $oldLogin)->assertUnauthorized();
    $this->postJson('/api/v1/auth/login', [...$oldLogin, 'password' => $payload['password']])
        ->assertOk()->assertJsonPath('data.user.id', $owner->id);
});
