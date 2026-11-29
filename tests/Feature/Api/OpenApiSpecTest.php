<?php

use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;

/**
 * Keeps docs/openapi.json honest: every v1 route must be documented, nothing
 * documented may be missing from the router, and every $ref must resolve.
 */
function openApiSpec(): array
{
    return json_decode(file_get_contents(base_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
}

it('is an OpenAPI 3.1 document', function () {
    $spec = openApiSpec();

    expect($spec['openapi'])->toBe('3.1.0')
        ->and($spec['servers'][0]['url'])->toEndWith('/api/v1')
        ->and($spec['paths'])->not->toBeEmpty();
});

it('documents exactly the routes of the v1 API', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn (RouteDefinition $route) => collect($route->methods())
            ->reject(fn (string $method) => $method === 'HEAD')
            ->map(fn (string $method) => $method.' '.substr($route->uri(), strlen('api/v1'))))
        ->sort()
        ->values()
        ->all();

    $documented = collect(openApiSpec()['paths'])
        ->flatMap(fn (array $operations, string $path) => collect(array_keys($operations))
            ->intersect(['get', 'post', 'put', 'patch', 'delete'])
            ->map(fn (string $method) => strtoupper($method).' '.$path))
        ->sort()
        ->values()
        ->all();

    expect($routes)->not->toBeEmpty()
        ->and($documented)->toBe($routes);
});

it('documents authentication on every protected route', function () {
    $spec = openApiSpec();

    collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'api/v1/'))
        ->each(function (RouteDefinition $route) use ($spec) {
            $path = substr($route->uri(), strlen('api/v1'));
            $method = strtolower(collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first());
            $protected = in_array('auth:sanctum', $route->gatherMiddleware(), true);

            expect(isset($spec['paths'][$path][$method]['security']))
                ->toBe($protected, "{$method} {$path}");
        });
});

it('only references components that exist', function () {
    $spec = openApiSpec();
    $refs = [];

    array_walk_recursive($spec, function ($value, $key) use (&$refs) {
        if ($key === '$ref') {
            $refs[] = $value;
        }
    });

    expect($refs)->not->toBeEmpty();

    foreach (array_unique($refs) as $ref) {
        $target = data_get($spec, str_replace('/', '.', substr($ref, 2)));

        expect($target)->not->toBeNull("Unresolved reference {$ref}");
    }
});
