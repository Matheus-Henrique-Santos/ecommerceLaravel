<?php

use App\Providers\AppServiceProvider;
use Illuminate\Testing\TestResponse;

/** A visit through the proxy at 10.0.0.5, which ended the HTTPS connection of $visitor. */
function throughProxy(string $visitor, string $method = 'GET', string $uri = '/entrar'): TestResponse
{
    return test()->call($method, 'http://loja.test'.$uri, server: [
        'REMOTE_ADDR' => '10.0.0.5',
        'HTTP_X_FORWARDED_FOR' => $visitor,
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'outra-loja.example',
    ]);
}

it('builds https links behind a trusted proxy', function (string $proxies) {
    AppServiceProvider::trustProxies($proxies);

    throughProxy('203.0.113.9')
        ->assertOk()
        ->assertSee('https://loja.test/css/style.css', escape: false)
        ->assertDontSee('http://loja.test', escape: false)
        ->assertDontSee('outra-loja.example');
})->with(['10.0.0.5', '192.168.0.0/16, 10.0.0.0/8', '*']);

it('limits each visitor behind the proxy, not the proxy', function () {
    AppServiceProvider::trustProxies('10.0.0.0/8');

    foreach (range(1, 5) as $ignored) {
        throughProxy('203.0.113.9', 'POST', '/contato')->assertRedirect();
    }

    throughProxy('203.0.113.9', 'POST', '/contato')->assertTooManyRequests();
    throughProxy('203.0.113.10', 'POST', '/contato')->assertRedirect();
});

it('ignores the headers of anyone else', function (string $proxies) {
    AppServiceProvider::trustProxies($proxies);

    throughProxy('203.0.113.9')->assertSee('http://loja.test/css/style.css', escape: false);

    foreach (range(1, 5) as $i) {
        throughProxy("203.0.113.{$i}", 'POST', '/contato')->assertRedirect();
    }

    throughProxy('203.0.113.99', 'POST', '/contato')->assertTooManyRequests();
})->with(['none configured' => '', 'another address' => '10.0.0.6']);
