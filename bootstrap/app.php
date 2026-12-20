<?php

use App\Exceptions\ApiErrorMessages;
use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('site.index'));
        // Changing the password signs out the other browsers (App\Accounts\ChangePassword).
        $middleware->authenticateSessions();
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );

        $exceptions->respond(
            fn (Response $response, Throwable $e, Request $request): Response => $request->is('api', 'api/*')
                ? ApiErrorMessages::translate($response, $e)
                : $response,
        );
    })->create();
