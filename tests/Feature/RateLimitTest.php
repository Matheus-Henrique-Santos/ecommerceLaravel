<?php

use Illuminate\Support\Facades\Route;

/**
 * @return array<string, string>
 */
function signUpForm(int $i): array
{
    return [
        'name' => "Cliente {$i}",
        'email' => "cliente{$i}@example.com",
        'password' => 'segredo123',
        'password_confirmation' => 'segredo123',
    ];
}

it('uses only named rate limiters, never the shared per-IP bucket of throttle:N,M', function () {
    // throttle:6,1 keys on the IP alone, so every route with a numeric throttle shares
    // one counter and a visitor using one form is locked out of the others. Package
    // routes (Livewire's upload-file uses throttle:60,1) are not ours to change.
    $numeric = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->getActionName(), 'App\\'))
        ->filter(fn ($route) => collect($route->gatherMiddleware())
            ->contains(fn ($middleware) => is_string($middleware) && preg_match('/^throttle:\d/', $middleware) === 1))
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($numeric)->toBe([]);
});

it('limits sign-ups to 6 per minute per IP with the store 429 page', function () {
    foreach (range(1, 6) as $i) {
        $this->post(route('register.store'), signUpForm($i))->assertRedirect(route('site.index'));
        auth()->logout();
    }

    $this->post(route('register.store'), signUpForm(7))
        ->assertTooManyRequests()
        ->assertSee('Muitas tentativas seguidas');
});

it('keeps the sign-up and the site forms in separate buckets', function () {
    foreach (range(1, 6) as $i) {
        $this->post(route('register.store'), signUpForm($i))->assertRedirect();
        auth()->logout();
    }
    $this->post(route('register.store'), signUpForm(7))->assertTooManyRequests();

    $this->post(route('newsletter.subscribe'), ['newsletter_email' => 'leitor@example.com'])->assertRedirect();
    $this->post(route('contact.store'), [
        'name' => 'Visitante',
        'email' => 'visitante@example.com',
        'subject' => 'other',
        'message' => 'Mensagem enviada depois de vários cadastros.',
    ])->assertRedirect(route('site.contato'));
});
