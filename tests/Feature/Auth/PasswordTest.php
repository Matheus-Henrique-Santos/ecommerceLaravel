<?php

use App\Accounts\ChangePassword;
use App\Cart\CartService;
use App\Jobs\SendPasswordResetLink;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Account\PasswordChanged;
use App\Notifications\Account\ResetPasswordLink;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    app()->setLocale('pt_BR');
    Notification::fake();
    $this->user = User::factory()->create(['email' => 'ana@example.com']);
});

/** The plain token of the only link sent to the user. */
function resetTokenFor(User $user): string
{
    $token = '';
    Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $link) use (&$token): bool {
        $token = $link->token;

        return true;
    });

    return $token;
}

it('answers the same for known and unknown e-mails, leaving the lookup to the queue', function () {
    Queue::fake();
    $answers = [];

    foreach (['Ana@Example.com ', 'ninguem@example.com'] as $email) {
        $response = $this->followingRedirects()->post(route('password.email'), ['email' => $email])->assertOk();
        preg_match('/role="status">([^<]+)</', (string) $response->getContent(), $status);
        $answers[] = $status[1] ?? null;
    }

    expect($answers[0])->toContain('Se houver uma conta com este e-mail')->toBe($answers[1]);
    Queue::assertPushed(SendPasswordResetLink::class, 2);
    Queue::assertPushed(SendPasswordResetLink::class, fn (SendPasswordResetLink $job) => $job->email === 'ana@example.com');
});

it('e-mails the link only to who has an account, once a minute, encrypted in the queue', function () {
    $this->post(route('password.email'), ['email' => 'ninguem@example.com'])->assertRedirect(route('password.request'));
    Notification::assertNothingSent();

    $this->post(route('password.email'), ['email' => 'ana@example.com']);
    $this->post(route('password.email'), ['email' => 'ana@example.com']);
    Notification::assertSentToTimes($this->user, ResetPasswordLink::class, 1);

    $link = new ResetPasswordLink('segredo');
    $mail = $link->toMail($this->user);
    expect($link)->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and(new SendPasswordResetLink('ninguem@example.com'))->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and((string) $mail->render())->toContain('/redefinir-senha/segredo?email=ana%40example.com')->toContain('60 minutos');
});

it('limits the requests for links per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('password.email'), ['email' => "cliente{$i}@example.com"])->assertRedirect();
    }

    $this->post(route('password.email'), ['email' => 'cliente6@example.com'])->assertTooManyRequests();
    $this->get(route('password.request'))->assertOk();
});

it('limits the requests for links per e-mail from any IP, the same for an e-mail without an account', function (string $email) {
    foreach (range(1, 3) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->post(route('password.email'), ['email' => $email])->assertRedirect(route('password.request'));
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->post(route('password.email'), ['email' => ' '.strtoupper($email)])
        ->assertTooManyRequests()
        ->assertSee('Muitas tentativas seguidas')
        ->assertSee('Espere 10 minutos');
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->post(route('password.email'), ['email' => 'outra@example.com'])->assertRedirect(route('password.request'));

    $this->travel(11)->minutes();
    $this->post(route('password.email'), ['email' => $email])->assertRedirect(route('password.request'));
})->with(['ana@example.com', 'ninguem@example.com']);

it('refuses an e-mail sent as a list with a validation error, not a crash', function () {
    $this->post(route('password.email'), ['email' => ['ana@example.com']])->assertSessionHasErrors('email');
    $this->post(route('password.update'), ['token' => 'x', 'email' => ['ana@example.com'], 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'])
        ->assertSessionHasErrors('email');
});

it('does the same work for a wrong link with or without an account or a pending link', function () {
    $hasher = app('hash');
    $form = ['token' => str_repeat('c', 64), 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'];
    $this->post(route('password.update'), ['email' => 'aquecer@example.com'] + $form); // caches the decoy
    $work = [];

    foreach (['unknown e-mail', 'account without a link', 'pending link'] as $case) {
        Hash::swap($hasher);
        DB::table('password_reset_tokens')->delete();
        $email = $case === 'unknown e-mail' ? 'ninguem@example.com' : 'ana@example.com';

        if ($case === 'pending link') {
            Password::createToken($this->user);
        }

        Hash::spy();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->post(route('password.update'), ['email' => $email] + $form)
            ->assertSessionHasErrors(['email' => 'Este link não vale mais. Peça um novo em "Esqueci minha senha".']);

        Hash::shouldHaveReceived('check')->once();
        Hash::shouldNotHaveReceived('make');
        $work[$case] = count(DB::getQueryLog());
        DB::disableQueryLog();
    }

    Hash::swap($hasher);
    expect(array_unique($work))->toHaveCount(1)
        ->and($work['unknown e-mail'])->toBeGreaterThan(0)
        ->and(Hash::check('password', $this->user->fresh()->password))->toBeTrue();
});

it('creates a new password from the link, which works once', function () {
    $this->user->createToken('celular');
    $this->post(route('password.email'), ['email' => 'ana@example.com']);
    $form = ['token' => resetTokenFor($this->user), 'email' => 'ANA@example.com', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'];

    $this->get(route('password.reset', ['token' => $form['token'], 'email' => 'ana@example.com']))
        ->assertOk()->assertSee('value="ana@example.com"', escape: false);
    $this->post(route('password.update'), $form)->assertRedirect(route('login'));

    $this->assertGuest();
    expect(Hash::check('novasenha1', $this->user->fresh()->password))->toBeTrue()
        ->and($this->user->tokens()->count())->toBe(0);
    Notification::assertSentToTimes($this->user, PasswordChanged::class, 1);

    $this->post(route('password.update'), ['password' => 'outrasenha2', 'password_confirmation' => 'outrasenha2'] + $form)
        ->assertSessionHasErrors(['email' => 'Este link não vale mais. Peça um novo em "Esqueci minha senha".']);
    expect(Hash::check('novasenha1', $this->user->fresh()->password))->toBeTrue();
});

it('refuses an expired link, a weak password and an unknown e-mail', function () {
    $token = Password::createToken($this->user);
    $form = ['token' => $token, 'email' => 'ana@example.com', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'];

    $this->post(route('password.update'), ['password' => 'curta', 'password_confirmation' => 'curta'] + $form)->assertSessionHasErrors('password');
    $this->post(route('password.update'), ['email' => 'ninguem@example.com'] + $form)
        ->assertSessionHasErrors(['email' => 'Este link não vale mais. Peça um novo em "Esqueci minha senha".']);

    $this->travel(61)->minutes();
    $this->post(route('password.update'), $form)->assertSessionHasErrors('email');
    expect(Hash::check('password', $this->user->fresh()->password))->toBeTrue();
});

it('changes the password of who is signed in, asking for the current one', function () {
    $this->user->createToken('celular');
    $pending = Password::createToken($this->user);
    $this->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'password']);
    $form = ['current_password' => 'password', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'];

    $this->put(route('account.password.update'), ['current_password' => 'errada'] + $form)
        ->assertSessionHasErrors(['current_password' => 'A senha atual não confere.']);
    $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertSessionHasErrors(['password' => 'Os campos nova senha e senha atual devem ser diferentes.']);

    $this->put(route('account.password.update'), $form)->assertRedirect(route('account.password.edit'));

    // This browser stays signed in; the links and tokens from before are gone.
    Auth::forgetGuards();
    $this->get(route('orders.index'))->assertOk()->assertSee(route('account.password.edit'));
    expect(Hash::check('novasenha1', $this->user->fresh()->password))->toBeTrue()
        ->and($this->user->tokens()->count())->toBe(0)
        ->and(Password::tokenExists($this->user->fresh(), $pending))->toBeFalse();
    Notification::assertSentToTimes($this->user, PasswordChanged::class, 1);
});

it('signs out a browser that entered with the old password', function () {
    $this->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'password']);
    Auth::forgetGuards();
    $this->get(route('orders.index'))->assertOk();

    // Changed somewhere else.
    app(ChangePassword::class)($this->user->fresh(), 'novasenha1');

    Auth::forgetGuards();
    $this->get(route('orders.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('limits the guesses of the current password per account', function () {
    $this->actingAs($this->user);
    $form = ['current_password' => 'errada', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'];

    foreach (range(1, 6) as $_) {
        $this->put(route('account.password.update'), $form)->assertSessionHasErrors('current_password');
    }

    $this->put(route('account.password.update'), $form)->assertTooManyRequests();
});

it('keeps visitors out of the change, and lets who is signed in ask for another link', function () {
    $this->get(route('account.password.edit'))->assertRedirect(route('login'));
    $this->get(route('login'))->assertSee(route('password.request'));
    $this->actingAs($this->user)->get(route('password.request'))->assertOk();
});

it('keeps the cart and the way to the checkout of a visitor who makes a new password', function () {
    $product = Product::factory()->create(['stock' => 5]);
    app(CartService::class)->add($product);
    $this->get(route('checkout'))->assertRedirect(route('login'));

    $this->post(route('password.update'), [
        'token' => Password::createToken($this->user),
        'email' => 'ana@example.com',
        'password' => 'novasenha1',
        'password_confirmation' => 'novasenha1',
    ])->assertRedirect(route('login'));
    $this->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'novasenha1'])
        ->assertRedirect(route('checkout'));

    expect($this->user->cart()->sole()->items()->sole()->product_id)->toBe($product->id);
});

it('ends the session of another account when the link is opened there', function () {
    $this->post(route('login.store'), ['login' => User::factory()->create()->email, 'password' => 'password']);

    $this->post(route('password.update'), [
        'token' => Password::createToken($this->user),
        'email' => 'ana@example.com',
        'password' => 'novasenha1',
        'password_confirmation' => 'novasenha1',
    ])->assertRedirect(route('login'));

    $this->assertGuest();
});

it('renews "keep me connected" in the browser that changed the password', function (bool $remembered) {
    $login = $this->post(route('login.store'), ['login' => 'ana@example.com', 'password' => 'password', 'remember' => $remembered]);
    $cookie = Auth::guard('web')->getRecallerName();

    if ($remembered) {
        $this->withCookie($cookie, (string) $login->getCookie($cookie)->getValue());
    }

    $changed = $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'])
        ->assertRedirect(route('account.password.edit'));

    $remembered
        ? expect((string) $changed->getCookie($cookie)?->getValue())->toContain((string) $this->user->fresh()->remember_token)
        : $changed->assertCookieMissing($cookie);
})->with(['with it' => true, 'without it' => false]);

it('tells the rules of a new password before it is typed', function (string $path) {
    $user = str_starts_with($path, '/conta') ? User::factory()->create() : null;

    ($user === null ? $this : $this->actingAs($user))->get($path)
        ->assertOk()
        ->assertSee('Pelo menos 8 caracteres, com letras e números.')
        ->assertSee('aria-describedby="password-hint', false);
})->with(['/cadastro', '/redefinir-senha/qualquer?email=ana@example.com', '/conta/senha']);
