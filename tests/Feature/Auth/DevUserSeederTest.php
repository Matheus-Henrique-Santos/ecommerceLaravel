<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevUserSeeder;

function devUsers(): int
{
    return User::query()->whereRaw('lower(username) = ?', ['matheus'])->count();
}

it('creates the development login in the local environment, once', function () {
    app()['env'] = 'local';

    $this->seed();
    $this->seed();

    expect(devUsers())->toBe(1);

    $user = User::query()->where('username', DevUserSeeder::USERNAME)->sole();

    expect($user->role)->toBe(Role::Admin);

    // Back to "testing" so the CSRF check is skipped as in every other feature test.
    app()['env'] = 'testing';

    $this->post(route('login.store'), ['login' => 'Matheus', 'password' => '123'])
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('never creates the development login in production, even when asked to', function () {
    app()['env'] = 'production';
    config(['app.dev_seed_user' => true]);

    // Called directly: through `db:seed` it would stop at the production
    // confirmation and the test would pass without the seeder ever running.
    app(DevUserSeeder::class)->setContainer(app())->__invoke();

    expect(devUsers())->toBe(0);
});

it('seeds no demo account in production', function () {
    app()['env'] = 'production';

    app(DatabaseSeeder::class)->setContainer(app())->__invoke();

    expect(User::query()->count())->toBe(0);
});

it('skips the development login outside local unless DEV_SEED_USER is on', function () {
    app()['env'] = 'staging';

    $this->seed(DevUserSeeder::class);
    expect(devUsers())->toBe(0);

    config(['app.dev_seed_user' => true]);
    $this->seed(DevUserSeeder::class);
    expect(devUsers())->toBe(1);
});

it('does not rewrite the development login when seeded again', function () {
    app()['env'] = 'local';

    $this->seed(DevUserSeeder::class);
    $first = User::query()->where('username', DevUserSeeder::USERNAME)->sole();

    $this->travel(5)->minutes();
    $this->seed(DevUserSeeder::class);

    expect($first->fresh()->password)->toBe($first->password)
        ->and($first->fresh()->updated_at->equalTo($first->updated_at))->toBeTrue();
});

it('adopts an existing account with the development e-mail instead of failing', function () {
    app()['env'] = 'local';
    $existing = User::factory()->create(['email' => DevUserSeeder::EMAIL]);

    $this->seed(DevUserSeeder::class);

    expect(devUsers())->toBe(1)
        ->and(User::query()->where('username', DevUserSeeder::USERNAME)->sole()->id)->toBe($existing->id);
});
