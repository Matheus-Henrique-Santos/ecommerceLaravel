<?php

use App\Models\User;

it('promotes an existing user to admin', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->artisan('user:promote', ['email' => 'ana@example.com'])->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeTrue();
});

it('is a no-op for users who are already admins', function () {
    User::factory()->admin()->create(['email' => 'ana@example.com']);

    $this->artisan('user:promote', ['email' => 'ana@example.com'])
        ->expectsOutputToContain('already an admin')
        ->assertSuccessful();
});

it('finds the account whatever the case of the e-mail', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->artisan('user:promote', ['email' => ' Ana@Example.com '])->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeTrue();
});

it('takes the access from an admin, but never from the last one', function () {
    $ana = User::factory()->admin()->create(['email' => 'ana@example.com']);
    $rui = User::factory()->admin()->create(['email' => 'rui@example.com']);

    $this->artisan('user:demote', ['email' => 'ANA@example.com'])->assertSuccessful();
    expect($ana->fresh()->isAdmin())->toBeFalse();
    $this->actingAs($ana->fresh())->get(route('admin.dashboard'))->assertForbidden();

    $this->artisan('user:demote', ['email' => 'rui@example.com'])->expectsOutputToContain('only admin')->assertFailed();
    expect($rui->fresh()->isAdmin())->toBeTrue();

    $this->artisan('user:demote', ['email' => 'ana@example.com'])->expectsOutputToContain('not an admin')->assertSuccessful();
    $this->artisan('user:demote', ['email' => 'ninguem@example.com'])->assertFailed();
});

it('fails for unknown e-mails', function () {
    $this->artisan('user:promote', ['email' => 'ninguem@example.com'])->assertFailed();
});
