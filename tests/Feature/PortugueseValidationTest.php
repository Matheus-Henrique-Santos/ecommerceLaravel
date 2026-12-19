<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

beforeEach(fn () => app()->setLocale('pt_BR'));

it('summarizes the errors of an API answer in Portuguese', function () {
    $this->postJson('/api/v1/auth/tokens', [])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'O campo e-mail é obrigatório. (e mais 2 erros)');

    $this->getJson('/api/v1/products?per_page=abc&page=0')
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_ends_with($message, '(e mais 1 erro)'));
});

it('has a Portuguese message for every validation rule used in the app', function () {
    $code = collect(File::allFiles(app_path()))->map(fn ($file) => $file->getContents())->implode("\n");

    $missing = collect(Lang::get('validation', [], 'en'))->keys()
        ->filter(fn (string $rule) => preg_match("/'".preg_quote($rule, '/')."(:[^']*)?'|Rule::".str($rule)->camel()."\(/", $code) === 1)
        ->reject(fn (string $rule) => Lang::hasForLocale("validation.{$rule}", 'pt_BR'))
        ->values()->all();

    expect($missing)->toBe([]);
});
