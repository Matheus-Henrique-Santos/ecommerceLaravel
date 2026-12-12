<?php

use App\Payments\FakeGatewayInProduction;
use App\Payments\FakePaymentGateway;
use App\Payments\PaymentGateway;
use App\Providers\AppServiceProvider;

function resolveGatewayIn(string $environment, string $driver): PaymentGateway
{
    app()->detectEnvironment(fn () => $environment);
    config(['payments.default' => $driver]);
    app()->forgetInstance(PaymentGateway::class);

    return app(PaymentGateway::class);
}

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
    app()->forgetInstance(PaymentGateway::class);
});

it('refuses the fake gateway in production', function () {
    expect(fn () => resolveGatewayIn('production', 'fake'))
        ->toThrow(FakeGatewayInProduction::class, 'APP_ENV=production');
});

it('keeps the fake gateway everywhere else', function (string $environment) {
    expect(resolveGatewayIn($environment, 'fake'))->toBeInstanceOf(FakePaymentGateway::class);
})->with(['local', 'testing', 'staging']);

it('only refuses the fake driver, other drivers keep their own error', function () {
    expect(fn () => AppServiceProvider::ensurePaymentGatewayAllowed('fake', production: true))
        ->toThrow(FakeGatewayInProduction::class)
        ->and(fn () => AppServiceProvider::ensurePaymentGatewayAllowed('fake', production: false))
        ->not->toThrow(FakeGatewayInProduction::class)
        ->and(fn () => resolveGatewayIn('production', 'acme'))
        ->toThrow(InvalidArgumentException::class, 'Unsupported payment gateway [acme].');
});
