<?php

it('passes every payment and calendar setting of .env to the containers', function (string $config) {
    $root = dirname(__DIR__, 2);
    $compose = (string) file_get_contents("{$root}/compose.yaml");

    preg_match_all("/env\('([A-Z_]+)'/", (string) file_get_contents("{$root}/config/{$config}.php"), $variables);

    expect($variables[1])->not->toBeEmpty();

    foreach ($variables[1] as $variable) {
        expect($compose)->toContain("{$variable}: \${{$variable}:-");
    }
})->with(['payments', 'calendar']);

it('passes the trusted proxies to the containers', function () {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/compose.yaml'))->toContain('TRUSTED_PROXIES: ${TRUSTED_PROXIES:-}');
});

it('names the store in the containers, which sign the e-mails', function () {
    $root = dirname(__DIR__, 2);

    expect((string) file_get_contents("{$root}/compose.yaml"))->toContain('APP_NAME: Furniture')
        ->and((string) file_get_contents("{$root}/.env.example"))->toContain('APP_NAME=Furniture');
});
