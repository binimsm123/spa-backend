<?php

use App\Models\User;

it('matches customer names, emails, displayed IDs and formatted phone numbers', function (): void {
    actingAsSuperadmin();

    $customer = User::factory()->create([
        'display_name' => 'Directory Sample',
        'email' => 'directory.sample+tag@example.test',
        'mobile' => '9820000012',
    ])->assignRole('customer');

    User::factory()->create(['display_name' => $customer->display_name])->assignRole('staff');
    User::factory()->create(['display_name' => 'Unrelated Customer'])->assignRole('customer');

    foreach ([
        'directory',
        '  DIRECTORY   SAMPLE  ',
        'SAMPLE+TAG@EXAMPLE.TEST',
        strtoupper($customer->id),
        '9820000012',
        '00012',
        '+977 (98200) 00012',
        '00977-98200-00012',
    ] as $term) {
        $this->getJson('/api/v1/admin/customers?'.http_build_query(['q' => $term]))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $customer->id);
    }

    foreach (['missing customer', '%', '_', '!', '🔎', '()'] as $term) {
        $this->getJson('/api/v1/admin/customers?'.http_build_query(['q' => $term]))
            ->assertOk()->assertJsonPath('data.items', []);
    }

    foreach (['', '   '] as $term) {
        $this->getJson('/api/v1/admin/customers?'.http_build_query(['q' => $term]))
            ->assertOk()->assertJsonPath('data.pagination.total', 2);
    }
});

it('combines customer search with status, signup source, dates and server pagination', function (): void {
    actingAsSuperadmin();

    [$first, $second] = collect([
        ['created_at' => '2026-11-21 10:00:00'],
        ['created_at' => '2026-11-20 10:00:00'],
        ['created_at' => '2026-11-22 10:00:00', 'is_active' => true],
        ['created_at' => '2026-11-22 10:00:00', 'signup_from' => 'ios'],
        ['created_at' => '2026-11-19 10:00:00'],
    ])->map(fn ($overrides) => User::factory()->create([
        'display_name' => 'Filter Match',
        'is_active' => false,
        'signup_from' => 'android',
        ...$overrides,
    ])->assignRole('customer'))->all();

    $filters = [
        'q' => 'filter match',
        'status' => 'disabled',
        'signup_from' => 'android',
        'created_from' => '2026-11-20',
        'created_to' => '2026-11-22',
        'per_page' => 1,
    ];

    foreach ([1 => $first, 2 => $second] as $page => $customer) {
        $this->getJson('/api/v1/admin/customers?'.http_build_query([...$filters, 'page' => $page]))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.page', $page)
            ->assertJsonPath('data.items.0.id', $customer->id);
    }

    $this->getJson('/api/v1/admin/customers?'.http_build_query([...$filters, 'q' => $second->id]))
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.items.0.id', $second->id);

    $this->getJson('/api/v1/admin/customers?q='.str_repeat('x', 121))
        ->assertUnprocessable()->assertJsonValidationErrors(['q']);
});

it('finds customers beyond the first 100 rows', function (): void {
    actingAsSuperadmin();

    $older = User::factory()->create([
        'display_name' => 'Older Directory Customer',
        'created_at' => '2026-11-19 10:00:00',
    ])->assignRole('customer');

    User::factory()->count(100)->create(['created_at' => '2026-11-20 10:00:00'])
        ->each(fn (User $user) => $user->assignRole('customer'));

    $this->getJson('/api/v1/admin/customers?per_page=100')
        ->assertOk()
        ->assertJsonCount(100, 'data.items')
        ->assertJsonPath('data.pagination.total', 101)
        ->assertJsonPath('data.pagination.has_more', true);

    $this->getJson('/api/v1/admin/customers?per_page=100&page=2')
        ->assertOk()
        ->assertJsonPath('data.items.0.id', $older->id);

    $this->getJson('/api/v1/admin/customers?per_page=100&q=Older+Directory')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 1)
        ->assertJsonPath('data.items.0.id', $older->id);
});
