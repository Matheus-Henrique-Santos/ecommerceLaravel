<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::get('/_erro/{status}', fn (int $status) => abort($status));
        Route::get('/_erro-interno', fn () => throw new RuntimeException('segredo interno: senha do banco'));
        Route::get('/_manutencao', fn () => throw new HttpException(503, headers: ['Retry-After' => '60']));
    });
});

it('renders a branded page in Portuguese for each error status', function (int $status, string $heading) {
    config(['app.debug' => false]);

    $this->get("/_erro/{$status}")
        ->assertStatus($status)
        ->assertSee($heading)
        ->assertSee("Erro {$status}")
        ->assertSee('Furniture')
        ->assertSee(asset('css/style.css'), escape: false)
        ->assertSee(route('site.index'), escape: false)
        ->assertSee('<meta name="robots" content="noindex">', escape: false);
})->with([
    'not found' => [404, 'Página não encontrada'],
    'session expired' => [419, 'Sua sessão expirou'],
    'too many requests' => [429, 'Muitas tentativas seguidas'],
    'server error' => [500, 'Algo deu errado do nosso lado'],
    'maintenance' => [503, 'Estamos em manutenção'],
]);

it('keeps the 404 page for unknown routes, with a way back to the catalog', function () {
    $this->get('/rota-que-nao-existe')
        ->assertNotFound()
        ->assertSee('Página não encontrada')
        ->assertSee(route('site.shop'), escape: false);
});

it('hides the exception details on the 500 page in production mode', function () {
    config(['app.debug' => false]);

    $this->get('/_erro-interno')
        ->assertInternalServerError()
        ->assertSee('Algo deu errado do nosso lado')
        ->assertDontSee('segredo interno')
        ->assertDontSee('RuntimeException');
});

it('renders the error pages without the database, the cart or Livewire', function (int $status) {
    // A 500 caused by the database, or a 503 during maintenance, must still render.
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $html = view("errors.{$status}")->render();

    expect($queries)->toBe(0)
        ->and($html)->not->toContain('wire:')
        ->not->toContain('livewire');
})->with([404, 419, 429, 500, 503]);

it('links the 419 page back to the form only on this site', function () {
    $this->from('/contato')->get('/_erro/419')
        ->assertSee('href="'.url('/contato').'"', escape: false);

    foreach (['https://phishing.example/login', url('/').'.phishing.example/login'] as $referer) {
        $this->withHeader('referer', $referer)
            ->get('/_erro/419')
            ->assertDontSee('phishing.example')
            ->assertSee('Voltar e tentar de novo');
    }
});

it('keeps the Retry-After header of a maintenance response', function () {
    $this->get('/_manutencao')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertSee('Estamos em manutenção');
});
