<?php

use App\Models\HomeBanner;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('publishes each uploaded home banner with its own redirect URL', function (): void {
    Storage::fake('public');
    actingAsSuperadmin();

    $banners = [];
    foreach (['https://example.com/first', 'https://example.com/second'] as $redirectUrl) {
        $banner = $this->post('/api/v1/admin/home-banners', [
            'image' => UploadedFile::fake()->image('banner.png'),
            'redirect_url' => $redirectUrl,
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.redirect_url', $redirectUrl)
            ->assertJsonPath('data.destination_module', 'external')
            ->assertJsonPath('data.destination_reference', null)
            ->json('data');

        $path = HomeBanner::query()->findOrFail($banner['id'])->image_path;
        Storage::disk('public')->assertExists($path);
        expect($banner['image_url'])->toBe(url('storage/'.$path));
        $banners[] = $banner;
    }

    $latestFirst = array_reverse($banners);
    $this->getJson('/api/v1/admin/home-banners')->assertOk()->assertJsonPath('data', $latestFirst);

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/v1/home')->assertOk()
        ->assertJsonPath('data.banner', $latestFirst[0])
        ->assertJsonPath('data.banners', $latestFirst);
});

it('keeps the empty home response compatible and restricts banner creation', function (): void {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/v1/home')->assertOk()
        ->assertJsonPath('data.banner', null)
        ->assertJsonPath('data.banners', []);

    $this->postJson('/api/v1/admin/home-banners')->assertForbidden();

    actingAsSuperadmin();
    $this->postJson('/api/v1/admin/home-banners', ['redirect_url' => 'ftp://example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['image', 'redirect_url']);
});

it('publishes a banner with a module and its reference', function (string $module, string $reference): void {
    Storage::fake('public');
    actingAsSuperadmin();

    $banner = $this->post('/api/v1/admin/home-banners', [
        'image' => UploadedFile::fake()->image('banner.png'),
        'destination_module' => $module,
        'destination_reference' => $reference,
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.destination_module', $module)
        ->assertJsonPath('data.destination_reference', $reference)
        ->assertJsonPath('data.redirect_url', null)
        ->json('data');

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/v1/home')->assertOk()
        ->assertJsonPath('data.banner', $banner)
        ->assertJsonPath('data.banners.0', $banner);
})->with([
    ['services', 'deep-tissue-massage'],
    ['businesses', 'city-spa'],
    ['offers', '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
]);

it('requires a reference for an internal banner destination', function (): void {
    actingAsSuperadmin();

    $this->postJson('/api/v1/admin/home-banners', ['destination_module' => 'services'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['destination_reference']);
});

it('resolves the displayed banner references to mobile destination IDs', function (): void {
    [$business, $service] = createBusinessWithService();
    $offer = Offer::query()->create([
        'code' => 'BANNERDEAL', 'title' => 'Banner deal', 'discount_type' => 'fixed', 'discount_value' => 100,
        'starts_at' => now()->subDay(), 'expires_at' => now()->addDay(), 'status' => 'active',
    ]);
    $this->actingAs(User::factory()->create(), 'sanctum');

    foreach ([
        ['businesses', $business->slug, ['business_id' => $business->id]],
        ['businesses', $business->id, ['business_id' => $business->id]],
        ['services', $service->slug, ['business_id' => $business->id, 'service_id' => $service->id]],
        ['services', $service->id, ['business_id' => $business->id, 'service_id' => $service->id]],
        ['offers', 'bannerdeal', ['offer_id' => $offer->id]],
        ['offers', $offer->id, ['offer_id' => $offer->id]],
    ] as [$module, $reference, $destination]) {
        $banner = HomeBanner::query()->create([
            'image_path' => 'home-banners/test.png', 'destination_module' => $module, 'destination_reference' => $reference,
        ]);
        $this->getJson("/api/v1/home/banners/{$banner->id}/destination")
            ->assertOk()->assertJsonPath('data', ['destination_module' => $module, ...$destination]);
    }
});

it('refuses hidden banners and ambiguous or unavailable service references', function (): void {
    [$business, $service] = createBusinessWithService();
    [, $otherService] = createBusinessWithService();
    $otherService->update(['slug' => $service->slug]);
    $banner = HomeBanner::query()->create([
        'image_path' => 'home-banners/test.png', 'destination_module' => 'services', 'destination_reference' => $service->slug,
    ]);
    $endpoint = "/api/v1/home/banners/{$banner->id}/destination";
    $this->getJson($endpoint)->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'sanctum')->getJson($endpoint)->assertNotFound();

    $banner->update(['destination_reference' => $service->id]);
    $this->getJson($endpoint)->assertOk()->assertJsonPath('data.service_id', $service->id);
    $business->update(['is_online' => false]);
    $this->getJson($endpoint)->assertNotFound();
    $business->update(['is_online' => true]);
    $banner->forceFill(['is_hidden' => true])->save();
    $this->getJson($endpoint)->assertNotFound();
});

it('edits, hides, shows and deletes home banners', function (): void {
    Storage::fake('public');
    $admin = actingAsSuperadmin();
    Storage::disk('public')->put('home-banners/original.png', 'original');
    $banner = HomeBanner::query()->create([
        'image_path' => 'home-banners/original.png',
        'redirect_url' => 'https://example.com',
    ]);
    $endpoint = '/api/v1/admin/home-banners/'.$banner->id;

    $this->getJson($endpoint)->assertOk()->assertJsonPath('data.is_hidden', false);
    $this->patchJson($endpoint, [
        'destination_module' => 'services',
        'destination_reference' => 'massage',
    ])->assertOk()
        ->assertJsonPath('data.redirect_url', null)
        ->assertJsonPath('data.destination_reference', 'massage')
        ->assertJsonPath('data.image_url', url('storage/home-banners/original.png'));

    $this->post($endpoint, [
        '_method' => 'PATCH',
        'image' => UploadedFile::fake()->image('replacement.png'),
        'destination_module' => 'offers',
        'destination_reference' => 'special-offer',
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.destination_module', 'offers');

    $newPath = $banner->refresh()->image_path;
    Storage::disk('public')->assertMissing('home-banners/original.png');
    Storage::disk('public')->assertExists($newPath);

    $this->patchJson($endpoint.'/visibility', ['is_hidden' => true])
        ->assertOk()->assertJsonPath('data.is_hidden', true);
    $this->getJson('/api/v1/admin/home-banners')->assertOk()->assertJsonPath('data.0.is_hidden', true);

    $customer = User::factory()->create();
    $this->actingAs($customer, 'sanctum')->getJson('/api/v1/home')
        ->assertOk()->assertJsonPath('data.banner', null)->assertJsonPath('data.banners', []);

    $this->actingAs($admin, 'sanctum')->patchJson($endpoint.'/visibility', ['is_hidden' => false])
        ->assertOk()->assertJsonPath('data.is_hidden', false);
    $this->actingAs($customer, 'sanctum')->getJson('/api/v1/home')
        ->assertOk()->assertJsonPath('data.banner.id', $banner->id);

    $this->actingAs($admin, 'sanctum')->deleteJson($endpoint)->assertOk();
    $this->getJson($endpoint)->assertNotFound();
    $this->getJson('/api/v1/admin/home-banners')->assertOk()->assertJsonPath('data', []);
    Storage::disk('public')->assertMissing($newPath);
});
