<?php

namespace App\Livewire\Admin\Coupons;

use App\Enums\CouponType;
use App\Livewire\Forms\CouponForm;
use App\Models\Coupon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Discount coupons on one screen: create, edit, switch off and remove. Orders
 * keep the code and the discount they got, so editing a coupon only changes
 * the next purchases. Every action checks the permission again.
 */
class CouponManager extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    public CouponForm $form;

    public string $notice = '';

    public string $problem = '';

    public function mount(): void
    {
        Gate::authorize('access-admin');
    }

    /**
     * The discount is read as a percentage or as money depending on the type,
     * so changing the type also drops what was said about the discount.
     */
    public function updated(string $property): void
    {
        $this->resetErrorBag($property === 'form.type' ? ['form.type', 'form.value'] : $property);
    }

    public function edit(int $couponId): void
    {
        Gate::authorize('access-admin');

        $coupon = Coupon::query()->findOrFail($couponId);

        $this->startOver();
        $this->form->setCoupon($coupon);
    }

    public function startOver(): void
    {
        $this->form->reset();
        $this->reset('notice', 'problem');
        $this->resetErrorBag();
    }

    public function save(): void
    {
        Gate::authorize('access-admin');

        $this->reset('notice', 'problem');

        $coupon = $this->form->persist();

        $this->startOver();
        $this->notice = $coupon->wasRecentlyCreated ? "Cupom {$coupon->code} criado." : "Cupom {$coupon->code} atualizado.";
    }

    public function toggleActive(int $couponId): void
    {
        Gate::authorize('access-admin');

        $coupon = Coupon::query()->findOrFail($couponId);
        $coupon->update(['is_active' => ! $coupon->is_active]);

        $this->problem = '';
        $this->notice = $coupon->is_active ? "Cupom {$coupon->code} ligado." : "Cupom {$coupon->code} desligado.";
    }

    public function delete(int $couponId): void
    {
        Gate::authorize('access-admin');

        $coupon = Coupon::query()->findOrFail($couponId);

        if ($coupon->orders()->exists()) {
            $this->notice = '';
            $this->problem = "O cupom {$coupon->code} já foi usado em pedidos e não pode ser removido. Desligue-o para ninguém mais usar.";

            return;
        }

        $coupon->delete();

        $this->startOver();
        $this->notice = "Cupom {$coupon->code} removido.";
    }

    public function render(): View
    {
        return view('livewire.admin.coupons.coupon-manager', [
            'coupons' => Coupon::query()->withCount('orders')->latest('id')->paginate(self::PER_PAGE),
            'types' => CouponType::cases(),
        ]);
    }
}
