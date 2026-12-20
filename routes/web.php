<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderPaymentController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\ShowProductController;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('site.index');

Route::view('/shop', 'site.shop')->name('site.shop');
Route::get('/produto/{slug}', ShowProductController::class)->name('site.product');
Route::view('/sobre-nos', 'site.sobre-nos')->name('site.sobre-nos');
Route::get('/contato', [ContactController::class, 'create'])->name('site.contato');
Route::post('/contato', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');
Route::view('/cart', 'site.cart')->name('site.cart');

Route::post('/newsletter', [NewsletterController::class, 'store'])
    ->middleware('throttle:newsletter')
    ->name('newsletter.subscribe');
Route::get('/newsletter/cancelar/{token}', [NewsletterController::class, 'edit'])
    ->name('newsletter.unsubscribe');
Route::delete('/newsletter/cancelar/{token}', [NewsletterController::class, 'destroy'])
    ->middleware('throttle:newsletter-unsubscribe')
    ->name('newsletter.unsubscribe.destroy');

Route::post('/webhooks/pagamentos', PaymentWebhookController::class)->name('payments.webhook');

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [LoginController::class, 'create'])->name('login');
    Route::post('/entrar', [LoginController::class, 'store'])->name('login.store');
    Route::get('/cadastro', [RegisterController::class, 'create'])->name('register');
    Route::post('/cadastro', [RegisterController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');
});

// Not for guests only: the link in the e-mail, and asking for another when it expired,
// must work in a browser that is signed in.
Route::get('/esqueci-minha-senha', [ForgotPasswordController::class, 'create'])->name('password.request');
Route::post('/esqueci-minha-senha', [ForgotPasswordController::class, 'store'])
    ->middleware('throttle:password-email')
    ->name('password.email');
Route::get('/redefinir-senha/{token}', [ResetPasswordController::class, 'edit'])->name('password.reset');
Route::post('/redefinir-senha', [ResetPasswordController::class, 'update'])
    ->middleware('throttle:password-reset')
    ->name('password.update');

Route::post('/sair', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/conta/senha', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/conta/senha', [PasswordController::class, 'update'])
        ->middleware('throttle:password-change')
        ->name('account.password.update');

    Route::view('/checkout', 'site.checkout')->name('checkout');
    Route::get('/pedidos', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/pedidos/{order}', [OrderController::class, 'show'])
        ->can('view', 'order')
        ->name('orders.show');
    Route::post('/pedidos/{order}/pagamento', [OrderPaymentController::class, 'store'])
        ->can('view', 'order')
        ->middleware('throttle:order-payment')
        ->name('orders.payment.store');
    Route::get('/pedidos/{order}/boleto', [OrderPaymentController::class, 'boleto'])
        ->can('view', 'order')
        ->middleware('throttle:order-payment')
        ->name('orders.boleto');
});

Route::middleware(['auth', 'can:access-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/pedidos', [AdminOrderController::class, 'index'])
            ->can('viewAny', Order::class)
            ->name('orders.index');
        Route::get('/pedidos/{order}', [AdminOrderController::class, 'show'])
            ->can('manage', 'order')
            ->name('orders.show');

        Route::view('/categorias', 'admin.categories.index')->name('categories.index');
        Route::view('/cupons', 'admin.coupons.index')->name('coupons.index');
        Route::view('/newsletter', 'admin.newsletter.index')->name('newsletter.index');

        Route::get('/produtos', [ProductController::class, 'index'])
            ->can('viewAny', Product::class)
            ->name('products.index');
        Route::get('/produtos/novo', [ProductController::class, 'create'])
            ->can('create', Product::class)
            ->name('products.create');
        Route::get('/produtos/{product}/editar', [ProductController::class, 'edit'])
            ->can('update', 'product')
            ->name('products.edit');
    });
