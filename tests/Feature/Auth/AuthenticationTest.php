<?php

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

it('renders the login form', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertViewIs('auth.login');
});

it('logs a customer in and sends them to the storefront', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'login' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('site.index'));

    $this->assertAuthenticatedAs($user);
});

it('sends admins to the back office after login', function () {
    $admin = User::factory()->admin()->create();

    $this->post(route('login.store'), [
        'login' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('admin.dashboard'));
});

it('redirects to the originally requested page after login', function () {
    $admin = User::factory()->admin()->create();

    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'login' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('admin.dashboard'));
});

it('rejects invalid credentials', function () {
    $user = User::factory()->create();

    $this->from(route('login'))
        ->post(route('login.store'), [
            'login' => $user->email,
            'password' => 'senha-errada',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('locks the account out after too many failed attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, LoginRequest::MAX_ATTEMPTS) as $attempt) {
        $this->post(route('login.store'), ['login' => $user->email, 'password' => 'errada']);
    }

    $this->post(route('login.store'), [
        'login' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('logs the user out and invalidates the session', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('site.index'));

    $this->assertGuest();
});

it('shows account links according to authentication state', function () {
    $this->get(route('site.shop'))
        ->assertSee(route('login'), escape: false)
        ->assertDontSee(route('admin.dashboard'), escape: false);

    $this->actingAs(User::factory()->admin()->create(['name' => 'Ana Admin']))
        ->get(route('site.shop'))
        ->assertSee('Ana Admin')
        ->assertSee(route('admin.dashboard'), escape: false)
        ->assertSee(route('logout'), escape: false);
});

it('accepts the user name, in any case, instead of the e-mail', function () {
    $user = User::factory()->create();
    $user->forceFill(['username' => 'Joana'])->save();

    $this->post(route('login.store'), [
        'login' => ' joANA ',
        'password' => 'password',
    ])->assertRedirect(route('site.index'));

    $this->assertAuthenticatedAs($user);
});

it('does not treat an unknown user name as an e-mail or vice versa', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    $user->forceFill(['username' => 'outra'])->save();

    $this->post(route('login.store'), ['login' => 'ana', 'password' => 'password'])
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('keeps user names unique regardless of case', function () {
    User::factory()->create()->forceFill(['username' => 'Matheus'])->save();

    expect(fn () => User::factory()->create()->forceFill(['username' => 'MATHEUS'])->save())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('accepts the e-mail in any case', function () {
    $user = User::factory()->create(['email' => 'cliente@example.com']);

    $this->post(route('login.store'), ['login' => 'Cliente@Example.COM', 'password' => 'password'])
        ->assertRedirect(route('site.index'));

    $this->assertAuthenticatedAs($user);
});
