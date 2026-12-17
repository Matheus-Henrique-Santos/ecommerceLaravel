<?php

use App\Calendar\BusinessDays;
use App\Calendar\CalendarioApiBusinessDays;
use App\Calendar\LocalBusinessDays;
use App\Models\Order;
use App\Payments\PaymentGateway;
use App\Payments\StartPayment;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function spDay(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, BusinessDays::TIMEZONE);
}

function useCalendarioApi(array $overrides = []): BusinessDays
{
    config([
        'calendar.driver' => 'calendario-api',
        'calendar.drivers.calendario-api' => array_merge([
            'url' => 'https://calendario.test',
            'key' => 'ca_test_key',
            'calendar' => 'banking',
            'timeout' => 2,
        ], $overrides),
    ]);
    app()->forgetInstance(BusinessDays::class);

    return app(BusinessDays::class);
}

describe('local banking calendar', function () {
    it('computes Easter', function (int $year, string $easter) {
        expect(LocalBusinessDays::easter($year)->toDateString())->toBe($easter);
    })->with([[2024, '2024-03-31'], [2025, '2025-04-20'], [2026, '2026-04-05'], [2027, '2027-03-28'], [2038, '2038-04-25']]);

    it('closes on national and banking holidays', function (string $date, bool $business) {
        expect((new LocalBusinessDays)->isBusinessDay(spDay($date)))->toBe($business);
    })->with([
        'Carnival Monday' => ['2026-02-16', false],
        'Carnival Tuesday' => ['2026-02-17', false],
        'Ash Wednesday' => ['2026-02-18', true],
        'Good Friday' => ['2026-04-03', false],
        'Tiradentes' => ['2026-04-21', false],
        'Corpus Christi' => ['2026-06-04', false],
        'Consciência Negra since 2024' => ['2026-11-20', false],
        'Consciência Negra before 2024' => ['2023-11-20', true],
        'Christmas Eve stays open (ANBIMA)' => ['2026-12-24', true],
        'Christmas' => ['2026-12-25', false],
        'Saturday' => ['2026-12-19', false],
        'ordinary Wednesday' => ['2026-12-23', true],
    ]);

    it('moves to the next business day and counts business days forward', function () {
        $days = new LocalBusinessDays;

        expect($days->nextBusinessDay(spDay('2026-02-14'))->toDateString())->toBe('2026-02-18')
            ->and($days->nextBusinessDay(spDay('2026-12-23'))->toDateString())->toBe('2026-12-23')
            ->and($days->add(spDay('2026-02-13'), 1)->toDateString())->toBe('2026-02-18')
            ->and($days->add(spDay('2026-12-24'), 1)->toDateString())->toBe('2026-12-28')
            ->and($days->add(spDay('2026-04-01'), 2)->toDateString())->toBe('2026-04-06')
            ->and($days->add(spDay('2026-12-23'), 0)->toDateString())->toBe('2026-12-23');
    });

    it('uses the calendar day in São Paulo, not in UTC', function () {
        // 23:30 of 24/12 in São Paulo is already Christmas in UTC.
        expect((new LocalBusinessDays)->isBusinessDay(Carbon::parse('2026-12-25 02:30', 'UTC')))->toBeTrue();
    });
});

describe('calendario-api driver', function () {
    it('asks the service for the banking calendar with the key', function () {
        $days = useCalendarioApi();
        Http::fake(['calendario.test/v1/business-days/add*' => Http::response(
            ['calendar' => 'banking', 'date' => '2026-12-23', 'days' => 1, 'result' => '2026-12-24'], 200, ['ETag' => '"v1"'],
        )]);

        expect($days->add(spDay('2026-12-23'), 1)->toDateString())->toBe('2026-12-24');

        Http::assertSent(fn (HttpRequest $request) => str_starts_with($request->url(), 'https://calendario.test/v1/business-days/add?')
            && $request['date'] === '2026-12-23'
            && (int) $request['days'] === 1
            && $request['calendar'] === 'banking'
            && $request->hasHeader('Authorization', 'Bearer ca_test_key'));
    });

    it('uses a calendar of the store on the service', function () {
        $days = useCalendarioApi(['calendar' => '0193a6f2-0000-7000-8000-000000000001']);
        Http::fake(['*' => Http::response(['result' => '2026-07-10'], 200)]);

        expect($days->nextBusinessDay(spDay('2026-07-09'))->toDateString())->toBe('2026-07-10');

        Http::assertSent(fn (HttpRequest $request) => $request['calendar'] === '0193a6f2-0000-7000-8000-000000000001'
            && $request['rule'] === 'following');
    });

    it('caches answers for a day and revalidates them by ETag after that', function () {
        $days = useCalendarioApi();
        Http::fakeSequence('calendario.test/*')
            ->push(['business_day' => false, 'reason' => 'holiday'], 200, ['ETag' => '"v1"'])
            ->push(null, 304);

        expect($days->isBusinessDay(spDay('2026-12-25')))->toBeFalse()
            ->and($days->isBusinessDay(spDay('2026-12-25')))->toBeFalse();
        Http::assertSentCount(1);

        $this->travel(25)->hours();

        expect($days->isBusinessDay(spDay('2026-12-25')))->toBeFalse();
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('If-None-Match', '"v1"'));
    });

    it('falls back to the local calendar when the service is down, refuses or answers nonsense', function (string $scenario) {
        $days = useCalendarioApi();
        Log::spy();
        Http::fake(['*' => match ($scenario) {
            'down' => fn () => throw new ConnectionException('Connection refused'),
            'unauthorized' => Http::response(['code' => 'unauthorized'], 401),
            'server error' => Http::response(['code' => 'internal'], 500),
            'no result' => Http::response(['calendar' => 'banking'], 200),
        }]);

        expect($days->add(spDay('2026-12-24'), 1)->toDateString())->toBe('2026-12-28')
            ->and($days->isBusinessDay(spDay('2026-02-16')))->toBeFalse();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'local banking calendar'));
    })->with(['down', 'unauthorized', 'server error', 'no result']);

    it('refuses to start without url or key', function (string $field) {
        expect(fn () => useCalendarioApi([$field => '']))->toThrow(InvalidArgumentException::class);
    })->with(['url', 'key']);

    it('refuses an unknown driver', function () {
        config(['calendar.driver' => 'outlook']);
        app()->forgetInstance(BusinessDays::class);

        expect(fn () => app(BusinessDays::class))->toThrow(InvalidArgumentException::class);
    });

    it('is the local calendar by default', function () {
        expect(app(BusinessDays::class))->toBeInstanceOf(LocalBusinessDays::class)
            ->and(useCalendarioApi())->toBeInstanceOf(CalendarioApiBusinessDays::class);
    });
});

describe('boleto due date and grace period', function () {
    beforeEach(function () {
        config([
            'payments.default' => 'boleto-api',
            'payments.gateways.boleto-api' => [
                'url' => 'https://boletos.test', 'key' => 'bo_test_key', 'webhook_secret' => 'whsec_test',
                'due_days' => 1, 'grace_days' => 3, 'timeout' => 5,
            ],
        ]);
        app()->forgetInstance(PaymentGateway::class);
    });

    it('never makes the boleto due on a holiday and counts the grace in banking days', function (string $placedSp, string $due, string $expires) {
        $order = Order::factory()->create([
            'total_cents' => 15_990,
            'customer_document' => '52998224725',
            'placed_at' => Carbon::parse($placedSp, BusinessDays::TIMEZONE)->utc(),
        ]);
        Http::fake(['boletos.test/v1/boletos' => fn (HttpRequest $request) => Http::response([
            'id' => '0193a6f2-5b4c-7d8e-9f01-23456789abcd', 'amountCents' => 15_990, 'dueDate' => $request['dueDate'],
            'digitableLine' => '99991090000000000700000000000017112345678901234',
        ], 201)]);

        $payment = app(StartPayment::class)->handle($order);

        Http::assertSent(fn (HttpRequest $request) => $request['dueDate'] === $due);
        expect($payment->fresh()->expires_at->setTimezone(BusinessDays::TIMEZONE)->format('Y-m-d H:i:s'))->toBe($expires);
    })->with([
        'Christmas Eve + 1 → after Christmas and the weekend' => ['2026-12-24 15:00', '2026-12-28', '2026-12-31 23:59:59'],
        'Friday before Carnival + 1 → Ash Wednesday' => ['2026-02-13 10:00', '2026-02-18', '2026-02-23 23:59:59'],
        'Wednesday before Good Friday + 1 → Thursday, grace skips the holiday' => ['2026-04-01 09:00', '2026-04-02', '2026-04-08 23:59:59'],
    ]);

    it('takes the dates from calendario-api when configured', function () {
        useCalendarioApi();
        app()->forgetInstance(PaymentGateway::class);
        Http::fake([
            'calendario.test/v1/business-days/adjust*' => Http::response(['result' => '2026-12-28'], 200),
            'calendario.test/v1/business-days/add*' => Http::response(['result' => '2026-12-31'], 200),
        ]);

        $expires = app(PaymentGateway::class)->expiresAt(Carbon::parse('2026-12-26', BusinessDays::TIMEZONE));

        expect($expires->format('Y-m-d H:i:s'))->toBe('2026-12-31 23:59:59');
        Http::assertSentCount(2);
    });
});
