<?php

use App\Cart\CartService;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Jobs\CancelBoletoCharge;
use App\Listeners\CancelOpenBoleto;
use App\Livewire\Checkout\CheckoutPage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Orders\OrderCancellation;
use App\Notifications\Orders\PaymentConfirmed;
use App\Notifications\Orders\RefundRequired;
use App\Orders\CancelOrder;
use App\Orders\ExpirePendingOrders;
use App\Payments\BoletoApiGateway;
use App\Payments\ChargeLookupRefused;
use App\Payments\OrderNotPayable;
use App\Payments\PaymentGateway;
use App\Payments\PaymentGatewayUnavailable;
use App\Payments\StartPayment;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

const BOLETO_ID = '0193a6f2-5b4c-7d8e-9f01-23456789abcd';

function useBoletoApi(array $overrides = []): BoletoApiGateway
{
    config([
        'payments.default' => 'boleto-api',
        'payments.gateways.boleto-api' => array_merge([
            'url' => 'https://boletos.test',
            'key' => 'bo_test_key',
            'webhook_secret' => 'whsec_test',
            'due_days' => 3,
            'grace_days' => 3,
            'timeout' => 5,
        ], $overrides),
    ]);
    app()->forgetInstance(PaymentGateway::class);

    return app(PaymentGateway::class);
}

/**
 * @return array<string, mixed>
 */
function issuedBoleto(int $amountCents, string $dueDate = '2026-12-21'): array
{
    return [
        'id' => BOLETO_ID,
        'ourNumber' => 7,
        'status' => 'registered',
        'amountCents' => $amountCents,
        'dueDate' => $dueDate,
        'digitableLine' => '99991090000000000700000000000017112345678901234',
        'digitableLineFormatted' => '99991.09000 00000.007000 00000.000171 1 12345678901234',
    ];
}

function boletoOrder(array $attributes = []): Order
{
    return Order::factory()->create(array_merge([
        'number' => '20261218-ABC123',
        'total_cents' => 15_990,
        'subtotal_cents' => 15_990,
        'customer_name' => 'Ana Souza',
        'customer_document' => '52998224725',
        // 23:30 of 18/12 in São Paulo, already 19/12 in UTC
        'placed_at' => Carbon::parse('2026-12-19 02:30', 'UTC'),
    ], $attributes));
}

/**
 * @param  array<string, mixed>  $data
 */
function boletoWebhook(string $type, array $data, ?int $timestamp = null, string $secret = 'whsec_test'): array
{
    $body = json_encode(['id' => 'evt-'.$type.'-1', 'type' => $type, 'createdAt' => '2026-12-20T10:00:00Z', 'data' => $data], JSON_THROW_ON_ERROR);
    $t = $timestamp ?? time();

    return ['body' => $body, 'signature' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret)];
}

function postBoletoWebhook(array $webhook)
{
    return test()->call('POST', route('payments.webhook'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_BOLETO_SIGNATURE' => $webhook['signature'],
    ], content: $webhook['body']);
}

function fillBoletoCheckout($component, string $document)
{
    return $component
        ->set('form.zipCode', '01310100')
        ->set('form.street', 'Avenida Paulista')
        ->set('form.number', '1000')
        ->set('form.district', 'Bela Vista')
        ->set('form.city', 'São Paulo')
        ->set('form.state', 'sp')
        ->set('form.document', $document);
}

describe('configuration', function () {
    it('refuses to resolve the driver without url, key or webhook secret', function (string $field) {
        expect(fn () => useBoletoApi([$field => '']))->toThrow(InvalidArgumentException::class);
    })->with(['url', 'key', 'webhook_secret']);

    it('asks checkout for the payer document only with this driver', function () {
        expect(app(PaymentGateway::class)->requiresPayerDocument())->toBeFalse()
            ->and(useBoletoApi()->requiresPayerDocument())->toBeTrue();
    });
});

describe('issuing', function () {
    it('issues the boleto with an idempotency key from the order and a due date from when it was placed', function () {
        useBoletoApi();
        $order = boletoOrder();
        Http::fake(['boletos.test/v1/boletos' => Http::response(issuedBoleto(15_990), 201)]);

        $payment = app(StartPayment::class)->handle($order);

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://boletos.test/v1/boletos'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer bo_test_key')
            && $request->hasHeader('Idempotency-Key', 'pedido-20261218-ABC123')
            && $request->data() === [
                'payer' => ['name' => 'Ana Souza', 'document' => '52998224725'],
                'amountCents' => 15_990,
                // placed on 18/12 in São Paulo + 3 days
                'dueDate' => '2026-12-21',
            ]);

        expect($payment->gateway)->toBe('boleto-api')
            ->and($payment->reference)->toBe(BOLETO_ID)
            ->and($payment->status)->toBe(PaymentStatus::Pending)
            ->and($payment->details)->toMatchArray([
                'digitable_line' => '99991.09000 00000.007000 00000.000171 1 12345678901234',
                'due_date' => '2026-12-21',
                'our_number' => 7,
            ])
            ->and($payment->fresh()->expires_at->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i:s'))->toBe('2026-12-24 23:59:59');
    });

    it('keeps the order for business days after the last payable day', function (string $due, string $expires) {
        $expiresAt = useBoletoApi()->expiresAt(Carbon::parse($due, 'America/Sao_Paulo'));

        expect($expiresAt->format('Y-m-d H:i:s'))->toBe($expires);
    })->with([
        'due on a friday' => ['2026-12-18', '2026-12-23 23:59:59'],
        'due on a saturday, payable on monday' => ['2026-12-19', '2026-12-24 23:59:59'],
        'due on a sunday, payable on monday' => ['2026-12-20', '2026-12-24 23:59:59'],
        'due on a wednesday' => ['2026-12-16', '2026-12-21 23:59:59'],
    ]);

    it('retries server errors and gives up without storing a payment', function () {
        useBoletoApi();
        $order = boletoOrder();
        Http::fake(['*' => Http::response(['code' => 'unavailable', 'title' => 'Indisponível'], 503)]);

        expect(fn () => app(StartPayment::class)->handle($order))->toThrow(PaymentGatewayUnavailable::class);

        Http::assertSentCount(3);
        expect(Payment::count())->toBe(0);
    });

    it('does not retry a refused request', function () {
        useBoletoApi();
        $order = boletoOrder();
        Http::fake(['*' => Http::response(['code' => 'invalid_document', 'title' => 'Documento inválido'], 422)]);

        expect(fn () => app(StartPayment::class)->handle($order))->toThrow(PaymentGatewayUnavailable::class);

        Http::assertSentCount(1);
    });

    it('raises a critical alert with the order number when the order key was used for another boleto', function () {
        useBoletoApi();
        Log::spy();
        Http::fake(['*' => Http::response([
            'code' => 'idempotency_key_reused',
            'title' => 'Chave já usada com outro corpo',
            'detail' => 'payer Ana Souza 52998224725',
        ], 422)]);

        expect(fn () => app(StartPayment::class)->handle(boletoOrder()))->toThrow(PaymentGatewayUnavailable::class);

        Http::assertSentCount(1);
        Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context['order'] === '20261218-ABC123'
            && $context['code'] === 'idempotency_key_reused'
            && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), '52998224725'));
        Log::shouldNotHaveReceived('warning');
    });

    it('refuses a response that does not describe the boleto for this order', function (array $body) {
        useBoletoApi();
        Http::fake(['*' => Http::response($body, 201)]);

        expect(fn () => app(StartPayment::class)->handle(boletoOrder()))->toThrow(PaymentGatewayUnavailable::class)
            ->and(Payment::count())->toBe(0);
    })->with([
        'no id' => [['amountCents' => 15_990]],
        'another amount' => [issuedBoleto(100)],
    ]);
});

describe('checkout', function () {
    beforeEach(function () {
        useBoletoApi();
        $this->customer = User::factory()->create();
        $this->actingAs($this->customer);
        app(CartService::class)->add(Product::factory()->create(['price_cents' => 15_990, 'stock' => 5]));
    });

    it('asks for the payer CPF/CNPJ and checks its digits', function (string $document) {
        $this->get(route('checkout'))->assertSee('CPF ou CNPJ de quem vai pagar');

        fillBoletoCheckout(Livewire::test(CheckoutPage::class), $document)
            ->call('placeOrder')
            ->assertHasErrors('form.document');

        expect(Order::count())->toBe(0);
    })->with(['empty' => [''], 'wrong digit' => ['529.982.247-24'], 'repeated' => ['111.111.111-11'], 'letters' => ['abc'], 'wrong digit with letters' => ['12.ABC.345/01DE-36']]);

    it('places the order and shows the boleto on the order page', function () {
        Http::fake(['boletos.test/v1/boletos' => Http::response(issuedBoleto(15_990), 201)]);

        fillBoletoCheckout(Livewire::test(CheckoutPage::class), '11.444.777/0001-61')
            ->call('placeOrder')
            ->assertHasNoErrors();

        $order = Order::query()->sole();
        expect($order->customer_document)->toBe('11444777000161')
            ->and($order->payment->reference)->toBe(BOLETO_ID);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('99991.09000 00000.007000 00000.000171 1 12345678901234')
            ->assertSee('21/12/2026')
            ->assertSee(route('orders.boleto', $order));
    });

    it('sends a CNPJ with letters to the service in upper case', function () {
        Http::fake(['boletos.test/v1/boletos' => Http::response(issuedBoleto(15_990), 201)]);

        // A numeric keypad on phones would leave no way to type the letters.
        $this->get(route('checkout'))->assertSee('wire:model="form.document" autocomplete="off" autocapitalize="characters"', false);

        fillBoletoCheckout(Livewire::test(CheckoutPage::class), '12.abc.345/01de-35')
            ->call('placeOrder')
            ->assertHasNoErrors();

        expect(Order::query()->sole()->customer_document)->toBe('12ABC34501DE35');
        Http::assertSent(fn (HttpRequest $request) => $request['payer']['document'] === '12ABC34501DE35');
    });

    it('keeps the order when the service is down and lets the customer try again', function () {
        Http::fake(['boletos.test/*' => Http::sequence()
            ->push(['code' => 'down'], 503)->push(['code' => 'down'], 503)->push(['code' => 'down'], 503)
            ->push(issuedBoleto(15_990), 200)]);

        fillBoletoCheckout(Livewire::test(CheckoutPage::class), '529.982.247-25')
            ->call('placeOrder')
            ->assertRedirect(route('orders.show', Order::query()->sole()));

        $order = Order::query()->sole();
        expect($order->status)->toBe(OrderStatus::Pending)->and($order->payment)->toBeNull();

        $this->get(route('orders.show', $order))->assertSee('Gerar cobrança');

        $this->post(route('orders.payment.store', $order))->assertRedirect(route('orders.show', $order));

        expect($order->fresh()->payment->reference)->toBe(BOLETO_ID);
        Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Idempotency-Key', 'pedido-'.$order->number));
    });

    it('does not let another customer open the charge of an order', function () {
        $order = boletoOrder();

        $this->post(route('orders.payment.store', $order))->assertForbidden();

        expect(Payment::count())->toBe(0);
    });
});

describe('boleto pdf', function () {
    beforeEach(function () {
        useBoletoApi();
        $this->order = boletoOrder();
        Payment::factory()->for($this->order)->create(['gateway' => 'boleto-api', 'reference' => BOLETO_ID]);
    });

    it('streams the pdf to the owner of the order', function () {
        Http::fake(['boletos.test/v1/boletos/'.BOLETO_ID.'/pdf' => Http::response('%PDF-1.7 boleto', 200, ['Content-Type' => 'application/pdf'])]);

        $this->actingAs($this->order->user)
            ->get(route('orders.boleto', $this->order))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('%PDF-1.7 boleto', false);
    });

    it('is forbidden to other customers', function () {
        Http::fake();

        $this->actingAs(User::factory()->create())->get(route('orders.boleto', $this->order))->assertForbidden();

        Http::assertNothingSent();
    });

    it('answers 503 when the service does not return a pdf', function () {
        Http::fake(['*' => Http::response('<html>erro</html>', 200)]);

        $this->actingAs($this->order->user)->get(route('orders.boleto', $this->order))->assertStatus(503);
    });

    it('is not offered anymore once the order was cancelled', function () {
        Http::fake();
        $this->order->forceFill(['status' => OrderStatus::Cancelled])->save();

        $this->actingAs($this->order->user)->get(route('orders.boleto', $this->order))->assertNotFound();

        Http::assertNothingSent();
    });

    it('is not found for charges that are not boletos', function () {
        $other = Order::factory()->create();
        Payment::factory()->for($other)->create();

        $this->actingAs($other->user)->get(route('orders.boleto', $other))->assertNotFound();
    });
});

describe('webhooks', function () {
    beforeEach(function () {
        useBoletoApi();
        $this->order = boletoOrder();
        $this->payment = Payment::factory()->for($this->order)->create(['gateway' => 'boleto-api', 'reference' => BOLETO_ID]);
    });

    it('approves the payment and pays the order on boleto.paid', function () {
        $webhook = boletoWebhook('boleto.paid', ['id' => BOLETO_ID, 'status' => 'paid', 'amountCents' => 15_990,
            'payment' => ['paidOn' => '2026-12-20', 'amountPaidCents' => 15_990, 'creditedOn' => '2026-12-21']]);

        postBoletoWebhook($webhook)->assertStatus(202)->assertJson(['duplicate' => false]);
        postBoletoWebhook($webhook)->assertStatus(202)->assertJson(['duplicate' => true]);

        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Approved)
            ->and($this->order->fresh()->status)->toBe(OrderStatus::Paid)
            ->and(PaymentWebhookEvent::sole()->gateway)->toBe('boleto-api');
    });

    it('settles the order when the boleto was paid late with fine and interest', function () {
        postBoletoWebhook(boletoWebhook('boleto.paid', ['id' => BOLETO_ID, 'status' => 'paid', 'amountCents' => 15_990,
            'payment' => ['paidOn' => '2026-12-23', 'amountPaidCents' => 16_290, 'creditedOn' => '2026-12-24']]))
            ->assertStatus(202);

        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Approved)
            ->and($this->order->fresh()->status)->toBe(OrderStatus::Paid)
            ->and(PaymentWebhookEvent::sole()->payload['data']['payment']['amountPaidCents'])->toBe(16_290);
    });

    it('flags a payment below the charged amount instead of settling the order', function () {
        postBoletoWebhook(boletoWebhook('boleto.paid', ['id' => BOLETO_ID, 'status' => 'paid', 'amountCents' => 15_990,
            'payment' => ['paidOn' => '2026-12-20', 'amountPaidCents' => 15_000]]))
            ->assertStatus(202);

        expect(PaymentWebhookEvent::sole()->outcome)->toBe('rejected: amount mismatch')
            ->and($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
            ->and($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    });

    it('refuses the payment and cancels the order on boleto.canceled', function () {
        postBoletoWebhook(boletoWebhook('boleto.canceled', ['id' => BOLETO_ID, 'status' => 'canceled', 'amountCents' => 15_990, 'canceledBy' => 'bank']))
            ->assertStatus(202);

        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Refused)
            ->and($this->order->fresh()->status)->toBe(OrderStatus::Cancelled);
    });

    it('acknowledges boleto.overdue without storing anything', function () {
        postBoletoWebhook(boletoWebhook('boleto.overdue', ['id' => BOLETO_ID, 'status' => 'registered', 'amountCents' => 15_990]))
            ->assertStatus(202)
            ->assertJson(['ignored' => true]);

        expect(PaymentWebhookEvent::count())->toBe(0)
            ->and($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
    });

    it('rejects unsigned, expired, tampered or foreign signatures', function (Closure $mutate) {
        $webhook = $mutate(boletoWebhook('boleto.paid', ['id' => BOLETO_ID, 'amountCents' => 15_990,
            'payment' => ['amountPaidCents' => 15_990]]));

        postBoletoWebhook($webhook)->assertStatus(401);

        expect(PaymentWebhookEvent::count())->toBe(0);
    })->with([
        'missing' => [fn (array $w) => [...$w, 'signature' => '']],
        'expired' => [fn (array $w) => boletoWebhook('boleto.paid', json_decode($w['body'], true)['data'], time() - 301)],
        'from the future' => [fn (array $w) => boletoWebhook('boleto.paid', json_decode($w['body'], true)['data'], time() + 301)],
        'tampered body' => [fn (array $w) => [...$w, 'body' => str_replace('15990', '1', $w['body'])]],
        'another secret' => [fn (array $w) => boletoWebhook('boleto.paid', json_decode($w['body'], true)['data'], secret: 'whsec_other')],
        'fake gateway format' => [fn (array $w) => [...$w, 'signature' => 'sha256='.hash_hmac('sha256', $w['body'], 'whsec_test')]],
    ]);

    it('acknowledges event types it does not act on, so the service does not redeliver them', function (array $data) {
        postBoletoWebhook(boletoWebhook('boleto.registered', $data))
            ->assertStatus(202)
            ->assertJson(['ignored' => true]);

        expect(PaymentWebhookEvent::count())->toBe(0)
            ->and($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
    })->with([
        'same shape' => [['id' => BOLETO_ID, 'amountCents' => 15_990]],
        'another shape' => [['batch' => [1, 2, 3]]],
    ]);

    it('still rejects an unknown event that is not signed', function () {
        postBoletoWebhook([...boletoWebhook('boleto.registered', ['id' => BOLETO_ID]), 'signature' => 't=1,v1=00'])->assertStatus(401);
    });

    it('asks for a refund when the boleto is paid after the order was cancelled', function () {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        postBoletoWebhook(boletoWebhook('boleto.canceled', ['id' => BOLETO_ID, 'status' => 'canceled', 'amountCents' => 15_990, 'canceledBy' => 'client']))
            ->assertStatus(202);
        postBoletoWebhook(boletoWebhook('boleto.paid', ['id' => BOLETO_ID, 'status' => 'paid', 'amountCents' => 15_990,
            'payment' => ['paidOn' => '2026-12-22', 'amountPaidCents' => 15_990, 'creditedOn' => '2026-12-23']]))
            ->assertStatus(202);

        expect($this->payment->fresh()->status)->toBe(PaymentStatus::PaidAfterCancellation)
            ->and($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)
            ->and(PaymentWebhookEvent::query()->where('event_id', 'evt-boleto.paid-1')->value('outcome'))->toBe('paid after cancellation: refund required');
        Notification::assertSentTo($admin, RefundRequired::class);

        $this->actingAs($this->order->user)
            ->get(route('orders.show', $this->order))
            ->assertOk()
            ->assertSee('Pago após o cancelamento — será reembolsado')
            ->assertDontSee('Baixar boleto (PDF)');
    });

    it('rejects signed events without the paid amount or the boleto id', function (string $type, array $data) {
        postBoletoWebhook(boletoWebhook($type, $data))->assertStatus(400);
    })->with([
        'paid without payment' => ['boleto.paid', ['id' => BOLETO_ID, 'amountCents' => 15_990]],
        'no boleto id' => ['boleto.paid', ['amountCents' => 15_990, 'payment' => ['amountPaidCents' => 15_990]]],
    ]);
});

describe('expiration', function () {
    it('keeps a boleto order pending until its charge expires', function () {
        $product = Product::factory()->create(['stock' => 0]);
        $order = Order::factory()->create(['placed_at' => now()->subDays(2)]);
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'sku' => $product->sku,
            'unit_price_cents' => $order->total_cents, 'quantity' => 1, 'subtotal_cents' => $order->total_cents]);
        $payment = Payment::factory()->for($order)->create(['gateway' => 'boleto-api', 'expires_at' => now()->addDay()]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([])
            ->and($order->fresh()->status)->toBe(OrderStatus::Pending);

        $payment->forceFill(['expires_at' => now()->subMinute()])->save();

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([$order->number])
            ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
            ->and($product->fresh()->stock)->toBe(1);
    });
});

describe('payment races', function () {
    beforeEach(function () {
        useBoletoApi();
        $this->order = boletoOrder();
    });

    it('does not issue a boleto for an order that expired after the page was loaded', function () {
        $stale = Order::query()->findOrFail($this->order->id);
        Order::query()->whereKey($this->order->id)->update(['status' => OrderStatus::Cancelled->value]);
        Http::fake();

        expect(fn () => app(StartPayment::class)->handle($stale))->toThrow(OrderNotPayable::class);

        Http::assertNothingSent();
        expect(Payment::count())->toBe(0);
    });

    it('issues a single boleto for two clicks on "Gerar boleto"', function () {
        $first = Order::query()->findOrFail($this->order->id);
        $second = Order::query()->findOrFail($this->order->id);
        Http::fake(['boletos.test/v1/boletos' => Http::response(issuedBoleto(15_990), 201)]);

        $a = app(StartPayment::class)->handle($first);
        $b = app(StartPayment::class)->handle($second);

        expect($b->is($a))->toBeTrue()
            ->and(Payment::count())->toBe(1);
        Http::assertSentCount(1);
    });
});

describe('cancelling the boleto of a cancelled order', function () {
    beforeEach(function () {
        useBoletoApi();
        $this->order = boletoOrder(['placed_at' => now()->subDays(6)]);
        $this->payment = Payment::factory()->for($this->order)->create([
            'gateway' => 'boleto-api',
            'reference' => BOLETO_ID,
            'expires_at' => now()->subMinute(),
        ]);
    });

    it('listens to cancelled orders', function () {
        Event::fake();

        Event::assertListening(OrderCancelled::class, CancelOpenBoleto::class);
    });

    it('cancels the boleto on the service when the order expires', function () {
        Http::fake([
            'boletos.test/v1/boletos/'.BOLETO_ID => Http::response(issuedBoleto(15_990), 200),
            'boletos.test/v1/boletos/'.BOLETO_ID.'/cancel' => Http::response(['id' => BOLETO_ID, 'status' => 'canceled'], 200),
        ]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([$this->order->number]);

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://boletos.test/v1/boletos/'.BOLETO_ID.'/cancel'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer bo_test_key'));
        // The payment only changes when boleto.canceled arrives.
        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
    });

    it('queues the cancellation once the order is cancelled, whoever cancelled it', function () {
        Queue::fake([CancelBoletoCharge::class]);

        app(CancelOrder::class)->handle($this->order);

        Queue::assertPushed(CancelBoletoCharge::class, fn (CancelBoletoCharge $job) => $job->payment->is($this->payment));
    });

    it('leaves boletos that are no longer open alone', function (PaymentStatus $status) {
        Queue::fake([CancelBoletoCharge::class]);
        $this->payment->forceFill(['status' => $status])->save();

        app(CancelOrder::class)->handle($this->order);

        Queue::assertNotPushed(CancelBoletoCharge::class);
    })->with([PaymentStatus::Refused, PaymentStatus::Approved]);

    it('does not touch charges of other gateways', function () {
        Queue::fake([CancelBoletoCharge::class]);
        $this->payment->forceFill(['gateway' => 'fake'])->save();

        app(CancelOrder::class)->handle($this->order);

        Queue::assertNotPushed(CancelBoletoCharge::class);
    });

    it('accepts a boleto that was already cancelled', function () {
        Http::fake([
            'boletos.test/v1/boletos/'.BOLETO_ID.'/cancel' => Http::response(['code' => 'not_cancelable'], 409),
            'boletos.test/v1/boletos/'.BOLETO_ID => Http::response([...issuedBoleto(15_990), 'status' => 'canceled'], 200),
        ]);
        $job = (new CancelBoletoCharge($this->payment))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        $job->assertNotFailed();
        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
            ->and(PaymentWebhookEvent::count())->toBe(0);
    });

    it('retries with backoff when the service fails', function () {
        Http::fake(['*' => Http::response(['code' => 'unavailable'], 503)]);
        $job = new CancelBoletoCharge($this->payment);

        expect(fn () => app()->call([$job, 'handle']))->toThrow(PaymentGatewayUnavailable::class)
            ->and($job->tries)->toBe(5)
            ->and($job->backoff)->toBe([30, 120, 300, 900]);
    });

    it('gives up at once when the service refuses the cancellation', function () {
        Log::spy();
        Http::fake(['*' => Http::response(['code' => 'boleto_not_found', 'title' => 'Boleto não encontrado'], 404)]);
        $job = (new CancelBoletoCharge($this->payment))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        $job->assertFailed();
        Http::assertSentCount(1);
    });

    it('logs the order to be handled by hand when it gives up', function () {
        Log::spy();

        (new CancelBoletoCharge($this->payment))->failed(new PaymentGatewayUnavailable('fora do ar'));

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $context['order_id'] === $this->order->id
            && $context['reference'] === BOLETO_ID);
    });

    it('skips a boleto that stopped being pending before the job ran', function () {
        Http::fake();
        $job = new CancelBoletoCharge($this->payment);
        $this->payment->forceFill(['status' => PaymentStatus::Approved])->save();

        app()->call([$job, 'handle']);

        Http::assertNothingSent();
    });
});

describe('boletos paid without the webhook arriving', function () {
    beforeEach(function () {
        Notification::fake();
        useBoletoApi();
        $this->admin = User::factory()->admin()->create();
        $this->order = boletoOrder(['placed_at' => now()->subDays(6)]);
        $this->payment = Payment::factory()->for($this->order)->create([
            'gateway' => 'boleto-api',
            'reference' => BOLETO_ID,
            'expires_at' => now()->subMinute(),
        ]);
        $this->paid = fn (int $cents) => [...issuedBoleto(15_990), 'status' => 'paid',
            'payer' => ['name' => 'Ana Souza', 'document' => '52998224725'],
            'payment' => ['paidOn' => '2026-12-21', 'amountPaidCents' => $cents]];
    });

    it('approves the order instead of cancelling it', function (int $cents) {
        Http::fake(['boletos.test/v1/boletos/'.BOLETO_ID => Http::response(($this->paid)($cents), 200)]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([]);

        expect($this->order->fresh()->status)->toBe(OrderStatus::Paid)
            ->and($this->payment->fresh()->status)->toBe(PaymentStatus::Approved);
        Notification::assertSentTo($this->order->user, PaymentConfirmed::class);
        Notification::assertNotSentTo($this->order->user, OrderCancellation::class);
        Http::assertNotSent(fn (HttpRequest $request) => $request->method() === 'POST');

        // Kept for auditing, without the payer's data.
        $event = PaymentWebhookEvent::query()->sole();
        expect($event->payload['payment']['amountPaidCents'])->toBe($cents)
            ->and(json_encode($event->payload))->not->toContain('52998224725');

        // The webhook arriving after all changes nothing.
        postBoletoWebhook(boletoWebhook('boleto.paid', ($this->paid)($cents)))->assertStatus(202);
        Notification::assertSentToTimes($this->order->user, PaymentConfirmed::class, 1);
    })->with(['the charge' => 15_990, 'with fine and interest' => 16_400]);

    it('cancels the order of a boleto paid for less and asks for the refund', function () {
        Http::fake([
            'boletos.test/v1/boletos/'.BOLETO_ID.'/cancel' => Http::response(['code' => 'not_cancelable'], 409),
            'boletos.test/v1/boletos/'.BOLETO_ID => Http::response(($this->paid)(9_000), 200),
        ]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([$this->order->number]);

        expect($this->payment->fresh()->status)->toBe(PaymentStatus::PaidAfterCancellation);
        Notification::assertSentTo($this->admin, RefundRequired::class, fn (RefundRequired $n) => $n->receivedCents === 9_000);
    });

    it('asks for the refund when the order is cancelled before the payment is known', function () {
        Http::fake([
            'boletos.test/v1/boletos/'.BOLETO_ID.'/cancel' => Http::response(['code' => 'not_cancelable'], 409),
            'boletos.test/v1/boletos/'.BOLETO_ID => Http::response(($this->paid)(15_990), 200),
        ]);

        app(CancelOrder::class)->handle($this->order);

        expect($this->payment->fresh()->status)->toBe(PaymentStatus::PaidAfterCancellation);
        Notification::assertSentTimes(RefundRequired::class, 1);
    });

    it('keeps the order without a clear answer from the service', function (int $status, array $body) {
        Http::fake(['*' => Http::response($body, $status)]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([])
            ->and($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    })->with([
        'service down' => [503, ['code' => 'unavailable']],
        'key without boletos:read' => [403, ['code' => 'scope_required']],
        'unknown boleto' => [404, ['code' => 'boleto_not_found']],
        'unknown status' => [200, ['id' => BOLETO_ID, 'status' => 'disputed', 'amountCents' => 15_990]],
    ]);

    it('expires the orders that do not depend on the service while it is down, and asks it only once', function () {
        Http::fake(['*' => Http::response(['code' => 'unavailable'], 503)]);
        $other = Payment::factory()->for(Order::factory()->create(['placed_at' => now()->subDays(7)]))
            ->create(['gateway' => 'boleto-api', 'expires_at' => now()->subMinute()]);
        $uncharged = Order::factory()->create(['placed_at' => now()->subHour()]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([$uncharged->number])
            ->and($other->order->fresh()->status)->toBe(OrderStatus::Pending);
        // One boleto, with its 3 attempts.
        Http::assertSentCount(3);
    });

    it('a boleto the service does not know does not hold the next ones', function () {
        $unknown = Payment::factory()->for(Order::factory()->create(['placed_at' => now()->subDays(7)]))
            ->create(['gateway' => 'boleto-api', 'reference' => 'perdido', 'expires_at' => now()->subMinute()]);
        Http::fake([
            'boletos.test/v1/boletos/perdido' => Http::response(['code' => 'boleto_not_found'], 404),
            'boletos.test/v1/boletos/'.BOLETO_ID => Http::response(issuedBoleto(15_990), 200),
            'boletos.test/v1/boletos/'.BOLETO_ID.'/cancel' => Http::response(['status' => 'canceled'], 200),
        ]);

        expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([$this->order->number])
            ->and($unknown->order->fresh()->status)->toBe(OrderStatus::Pending);
    });

    it('does not take a refused lookup as a boleto that was not paid', function () {
        Http::fake([
            'boletos.test/v1/boletos/'.BOLETO_ID.'/cancel' => Http::response(['code' => 'not_cancelable'], 409),
            'boletos.test/v1/boletos/'.BOLETO_ID => Http::response(['code' => 'scope_required'], 403),
        ]);

        expect(fn () => app()->call([new CancelBoletoCharge($this->payment), 'handle']))->toThrow(ChargeLookupRefused::class);
    });
});
