<?php

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraints exist only on PostgreSQL.');
    }

    $this->payment = Payment::factory()->status(PaymentStatus::Approved)->create();

    $this->insertRefund = fn (int $cents) => DB::transaction(fn () => DB::table('payment_refunds')->insert([
        'payment_id' => $this->payment->id, 'refunded_cents' => $cents, 'created_at' => now(),
    ]));
});

it('accepts a refund of one cent or more', function () {
    ($this->insertRefund)(1);

    expect(DB::table('payment_refunds')->where('payment_id', $this->payment->id)->sum('refunded_cents'))->toEqual(1);
});

it('refuses in the database a refund of nothing or less', function (int $cents) {
    expect(fn () => ($this->insertRefund)($cents))
        ->toThrow(QueryException::class, 'payment_refunds_refunded_cents_check');

    expect(DB::table('payment_refunds')->where('payment_id', $this->payment->id)->count())->toBe(0);
})->with([0, -100]);

it('accepts a payment never refunded, refunded by nothing yet or above its value (boleto paid over)', function (string $refunded) {
    $value = match ($refunded) {
        'never' => null,
        'zero' => 0,
        'over' => (int) $this->payment->amount_cents + 500,
    };

    DB::table('payments')->where('id', $this->payment->id)->update(['refunded_cents' => $value]);

    expect($this->payment->fresh()->refunded_cents)->toBe($value);
})->with(['never', 'zero', 'over']);

it('refuses in the database a negative refunded total', function () {
    expect(fn () => DB::transaction(fn () => DB::table('payments')->where('id', $this->payment->id)->update(['refunded_cents' => -1])))
        ->toThrow(QueryException::class, 'payments_refunded_cents_check');

    expect($this->payment->fresh()->refunded_cents)->toBeNull();
});
