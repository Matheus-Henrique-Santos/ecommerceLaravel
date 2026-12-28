<?php

namespace App\Providers;

use App\Calendar\BusinessDays;
use App\Calendar\CalendarioApiBusinessDays;
use App\Calendar\LocalBusinessDays;
use App\Models\User;
use App\Payments\BoletoApiGateway;
use App\Payments\FakeGatewayInProduction;
use App\Payments\FakePaymentGateway;
use App\Payments\PaymentGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function (Application $app): PaymentGateway {
            $config = $app->make('config');
            $driver = (string) $config->get('payments.default');

            self::ensurePaymentGatewayAllowed($driver, $app->isProduction());

            return match ($driver) {
                'fake' => new FakePaymentGateway((string) $config->get('payments.gateways.fake.webhook_secret')),
                'boleto-api' => BoletoApiGateway::fromConfig(
                    $app->make(HttpFactory::class),
                    (array) $config->get('payments.gateways.boleto-api'),
                    $app->make(BusinessDays::class),
                ),
                default => throw new InvalidArgumentException("Unsupported payment gateway [{$driver}]."),
            };
        });

        $this->app->singleton(BusinessDays::class, function (Application $app): BusinessDays {
            $config = $app->make('config');
            $driver = (string) $config->get('calendar.driver');

            return match ($driver) {
                'local' => new LocalBusinessDays,
                'calendario-api' => CalendarioApiBusinessDays::fromConfig(
                    $app->make(HttpFactory::class),
                    $app->make(Cache::class),
                    (array) $config->get('calendar.drivers.calendario-api'),
                ),
                default => throw new InvalidArgumentException("Unsupported holiday driver [{$driver}]."),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fail on start-up rather than on the first checkout. Console commands are
        // left out so the image build (package:discover, no environment yet) and
        // maintenance commands still run; jobs and commands that actually touch the
        // gateway are refused when it is resolved (register() above).
        if (! $this->app->runningInConsole()) {
            self::ensurePaymentGatewayAllowed((string) config('payments.default'), $this->app->isProduction());
        }

        self::trustProxies((string) config('app.trusted_proxies'));

        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());

        // Authenticated clients are limited per account, anonymous ones per IP.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user('sanctum')?->getAuthIdentifier() ?: $request->ip()));

        // Each public form has its own bucket per IP. A bare `throttle:5,1` keys only on
        // the IP, so every throttled route shares one counter: signing up, subscribing to
        // the newsletter and unsubscribing would lock the visitor out of the contact form.
        // tests/Feature/RateLimitTest.php refuses numeric throttles on any route.
        foreach (['register' => 6, 'password-reset' => 10, 'newsletter' => 5, 'newsletter-unsubscribe' => 10, 'contact' => 5] as $form => $perMinute) {
            RateLimiter::for($form, fn (Request $request) => Limit::perMinute($perMinute)->by($form.'|'.$request->ip()));
        }

        // Asking for a link sends e-mail: per IP and per e-mail typed, from any IP (keyed by an
        // HMAC; with or without an account, the same limit and the same 429), so many addresses
        // cannot flood one inbox. A short window: whoever spams someone's e-mail blocks that
        // person's own request for at most 10 minutes.
        RateLimiter::for('password-email', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by('password-email|'.$request->ip()),
                Limit::perMinutes(10, 3)->by('password-email|email:'.hash_hmac('sha256', $email, (string) config('app.key'))),
            ];
        });

        // Opening a charge again and downloading the boleto call the payment provider.
        RateLimiter::for('order-payment', fn (Request $request) => Limit::perMinute(20)
            ->by('order-payment|'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Per account: the form asks for the current password, which must not be guessable here.
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(6)
            ->by('password-change|'.$request->user()?->getAuthIdentifier()));

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8)->letters()->numbers());
    }

    /**
     * Behind a proxy that ends HTTPS, the links would be http:// (blocked as mixed
     * content) and every visitor would share the proxy's address, hence the limits
     * per IP. The Host is not taken from a header: the proxy must pass the original.
     */
    public static function trustProxies(string $proxies): void
    {
        $proxies = array_values(array_filter(array_map(trim(...), explode(',', $proxies))));

        if ($proxies === []) {
            return;
        }

        TrustProxies::at($proxies === ['*'] ? '*' : $proxies);
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);
    }

    /**
     * @throws FakeGatewayInProduction
     */
    public static function ensurePaymentGatewayAllowed(string $driver, bool $production): void
    {
        if ($production && $driver === 'fake') {
            throw new FakeGatewayInProduction;
        }
    }
}
