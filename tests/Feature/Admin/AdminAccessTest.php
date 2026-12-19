<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;

it('redirects guests to the login page', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});

it('forbids customers from the back office', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('shows catalog figures to admins', function () {
    $category = Category::factory()->create();
    Product::factory()->for($category)->count(2)->create();
    Product::factory()->for($category)->inactive()->create();
    Product::factory()->for($category)->outOfStock()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewIs('admin.dashboard')
        ->assertViewHas('products', 4)
        ->assertViewHas('activeProducts', 3)
        ->assertViewHas('outOfStock', 1)
        ->assertViewHas('categories', 1);
});

it('shows what is waiting for the store and what came in this month', function () {
    // 1 Jan 02:30 in UTC is still 31 December in Brasília.
    $this->travelTo('2027-01-20 15:00:00');

    $paid = function (OrderStatus $status, PaymentStatus $payment, int $cents, string $paidAt): void {
        $order = Order::factory()->status($status)->create(['total_cents' => $cents]);
        Payment::factory()->for($order)->create(['status' => $payment, 'paid_at' => $paidAt, 'amount_cents' => $cents]);
    };

    $paid(OrderStatus::Paid, PaymentStatus::Approved, 10_000, '2027-01-01 03:30:00');
    $paid(OrderStatus::Delivered, PaymentStatus::Approved, 5_050, '2027-01-19 12:00:00');
    $paid(OrderStatus::Paid, PaymentStatus::Approved, 70_000, '2027-01-01 02:30:00');
    $paid(OrderStatus::Cancelled, PaymentStatus::Approved, 30_000, '2027-01-10 12:00:00');
    $paid(OrderStatus::Cancelled, PaymentStatus::PaidAfterCancellation, 30_000, '2027-01-10 12:00:00');
    $paid(OrderStatus::Cancelled, PaymentStatus::Refunded, 30_000, '2027-01-10 12:00:00');
    Order::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewHas('toShip', 2)
        ->assertViewHas('refundsPending', 2)
        ->assertSee('R$ 150,50');
});
