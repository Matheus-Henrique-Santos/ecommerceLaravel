<?php

use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Livewire\Admin\Coupons\CouponManager;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\ValueObjects\Money;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('keeps the page to admins', function () {
    $this->get(route('admin.coupons.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.coupons.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.coupons.index'))->assertOk()->assertSeeLivewire(CouponManager::class);
});

it('creates a coupon that checkout accepts on the days chosen, in Brasília', function () {
    Livewire::actingAs($this->admin)->test(CouponManager::class)
        ->set('form.code', ' natal50 ')
        ->set('form.type', 'fixed')
        ->set('form.value', '50,00')
        ->set('form.minimum', '300')
        ->set('form.startsOn', '2026-12-20')
        ->set('form.endsOn', '2026-12-25')
        ->set('form.maxUses', '100')
        ->set('form.oncePerCustomer', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Cupom NATAL50 criado.')
        ->assertSee('de 20/12/2026')
        ->assertSee('até 25/12/2026');

    $coupon = Coupon::findRedeemable('natal50');
    expect($coupon)->type->toBe(CouponType::Fixed)->value->toBe(5_000)->min_subtotal_cents->toBe(30_000)
        ->max_uses->toBe(100)->once_per_customer->toBeTrue();

    $customer = User::factory()->create();
    $accepts = function (string $utc) use ($coupon, $customer): bool {
        try {
            $coupon->ensureRedeemableBy($customer, Money::fromCents(30_000), Carbon::parse($utc, 'UTC'));

            return true;
        } catch (DomainException) {
            return false;
        }
    };

    expect($accepts('2026-12-20 02:59:00'))->toBeFalse()
        ->and($accepts('2026-12-20 03:00:00'))->toBeTrue()
        ->and($accepts('2026-12-26 02:59:00'))->toBeTrue()
        ->and($accepts('2026-12-26 03:00:00'))->toBeFalse();
});

it('edits a coupon showing what was typed', function () {
    $coupon = Coupon::factory()->fixed(5_000)->create(['code' => 'FRETE50', 'min_subtotal_cents' => 30_000,
        'expires_at' => '2027-01-01 02:59:59', 'times_used' => 3]);

    Livewire::actingAs($this->admin)->test(CouponManager::class)
        ->call('edit', $coupon->id)
        ->assertSet('form.value', '50,00')
        ->assertSet('form.minimum', '300,00')
        ->assertSet('form.endsOn', '2026-12-31')
        ->set('form.type', 'percentage')
        ->set('form.value', '15')
        ->set('form.minimum', ' ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Cupom FRETE50 atualizado.');

    expect($coupon->fresh())->type->toBe(CouponType::Percentage)->value->toBe(15)->min_subtotal_cents->toBe(0)
        ->times_used->toBe(3)
        ->and($coupon->fresh()->expires_at->format('Y-m-d H:i:s'))->toBe('2027-01-01 02:59:59');
});

it('keeps the hour a coupon ends when only other fields change', function () {
    $coupon = Coupon::factory()->create(['expires_at' => '2027-01-31 23:59:59']);

    $manager = Livewire::actingAs($this->admin)->test(CouponManager::class)
        ->call('edit', $coupon->id)
        ->set('form.minimum', '100')
        ->call('save');
    expect($coupon->fresh()->expires_at->format('Y-m-d H:i:s'))->toBe('2027-01-31 23:59:59');

    $manager->call('edit', $coupon->id)->set('form.endsOn', '')->call('save')->assertHasNoErrors();
    expect($coupon->fresh()->expires_at)->toBeNull();
});

it('refuses values the discount cannot have', function (array $fields, string $error) {
    Coupon::factory()->create(['code' => 'REPETIDO']);
    $manager = Livewire::actingAs($this->admin)->test(CouponManager::class)->set('form.code', 'NOVO')->set('form.value', '10');

    foreach ($fields as $field => $value) {
        $manager->set("form.{$field}", $value);
    }

    $manager->call('save')->assertHasErrors("form.{$error}");

    expect(Coupon::count())->toBe(1);
})->with([
    'no code' => [['code' => ''], 'code'],
    'code in use' => [['code' => 'repetido'], 'code'],
    'code with spaces' => [['code' => 'DEZ POR CENTO'], 'code'],
    'percentage over 100' => [['value' => '101'], 'value'],
    'percentage with decimals' => [['value' => '10,5'], 'value'],
    'zero' => [['value' => '0'], 'value'],
    'fixed without a number' => [['type' => 'fixed', 'value' => 'dez'], 'value'],
    'unknown type' => [['type' => 'brinde'], 'type'],
    'minimum without a number' => [['minimum' => 'cem'], 'minimum'],
    'ends before it starts' => [['startsOn' => '2026-12-25', 'endsOn' => '2026-12-24'], 'endsOn'],
    'impossible date' => [['startsOn' => '2026-02-30'], 'startsOn'],
    'no uses' => [['maxUses' => '0'], 'maxUses'],
]);

it('shows as on only the coupons checkout takes now', function (array $attributes, string $situation) {
    $coupon = Coupon::factory()->create($attributes);

    expect($coupon->situation())->toBe($situation);
    Livewire::actingAs($this->admin)->test(CouponManager::class)->assertSeeText($situation);
})->with([
    'on' => [['max_uses' => 2, 'times_used' => 1], 'Ligado'],
    'off' => [['is_active' => false], 'Desligado'],
    'not started' => [fn () => ['starts_at' => now()->addDay()], 'Agendado'],
    'ended' => [fn () => ['expires_at' => now()->subDay()], 'Vencido'],
    'used up' => [['max_uses' => 2, 'times_used' => 2], 'Esgotado'],
]);

it('drops the last result when the next coupon has errors', function () {
    Livewire::actingAs($this->admin)->test(CouponManager::class)
        ->set('form.code', 'NATAL')->set('form.value', '10')->call('save')
        ->assertSee('Cupom NATAL criado.')
        ->set('form.code', 'NATAL 10')->set('form.value', '10')->call('save')
        ->assertDontSee('Cupom NATAL criado.')
        ->assertSee('Use só letras sem acento');
});

it('switches a coupon off and removes only the ones no order used', function () {
    $used = Coupon::factory()->create(['code' => 'USADO']);
    Order::factory()->status(OrderStatus::Cancelled)->create(['coupon_id' => $used->id, 'coupon_code' => 'USADO']);
    $unused = Coupon::factory()->create();

    Livewire::actingAs($this->admin)->test(CouponManager::class)
        ->call('toggleActive', $used->id)
        ->assertSee('Cupom USADO desligado.')
        ->call('delete', $used->id)
        ->assertSee('não pode ser removido')
        ->call('delete', $unused->id);

    expect(Coupon::findRedeemable('USADO'))->toBeNull()
        ->and(Coupon::query()->pluck('code')->all())->toBe(['USADO']);
});

it('checks the permission again on every action', function (string $action, bool $withId) {
    $coupon = Coupon::factory()->create(['code' => 'ANTES']);
    $manager = Livewire::actingAs($this->admin)->test(CouponManager::class)->set('form.code', 'NOVO')->set('form.value', '10');
    $this->admin->forceFill(['role' => Role::Customer])->save();

    $manager->call($action, ...($withId ? [$coupon->id] : []))->assertForbidden();

    expect(Coupon::query()->where('is_active', true)->pluck('code')->all())->toBe(['ANTES']);
})->with([['save', false], ['edit', true], ['toggleActive', true], ['delete', true]]);

it('does not say that an ended coupon is on when it is switched on', function () {
    $ended = Coupon::factory()->create(['code' => 'PASSADO', 'is_active' => false, 'expires_at' => now()->subDay()]);
    $running = Coupon::factory()->create(['code' => 'VALENDO', 'is_active' => false]);

    Livewire::actingAs($this->admin)->test(CouponManager::class)
        ->call('toggleActive', $ended->id)
        ->assertSee('Cupom PASSADO ligado, mas segue vencido: edite para valer de novo.')
        ->call('toggleActive', $running->id)
        ->assertSee('Cupom VALENDO ligado.');
});
