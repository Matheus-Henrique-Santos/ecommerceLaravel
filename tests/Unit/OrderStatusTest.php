<?php

use App\Enums\OrderStatus;

it('allows only forward transitions', function (OrderStatus $from, OrderStatus $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'pending → paid' => [OrderStatus::Pending, OrderStatus::Paid, true],
    'pending → cancelled' => [OrderStatus::Pending, OrderStatus::Cancelled, true],
    'pending → shipped' => [OrderStatus::Pending, OrderStatus::Shipped, false],
    'paid → shipped' => [OrderStatus::Paid, OrderStatus::Shipped, true],
    'paid → cancelled' => [OrderStatus::Paid, OrderStatus::Cancelled, true],
    'paid → pending' => [OrderStatus::Paid, OrderStatus::Pending, false],
    'shipped → delivered' => [OrderStatus::Shipped, OrderStatus::Delivered, true],
    'shipped → cancelled' => [OrderStatus::Shipped, OrderStatus::Cancelled, false],
    'delivered → pending' => [OrderStatus::Delivered, OrderStatus::Pending, false],
    'cancelled → paid' => [OrderStatus::Cancelled, OrderStatus::Paid, false],
    'pending → pending' => [OrderStatus::Pending, OrderStatus::Pending, false],
]);

it('marks delivered and cancelled as final', function () {
    $final = array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $status) => $status->isFinal()));

    expect($final)->toBe([OrderStatus::Delivered, OrderStatus::Cancelled]);
});

it('has a label for every status', function (OrderStatus $status) {
    expect($status->label())->not->toBeEmpty();
})->with(OrderStatus::cases());
