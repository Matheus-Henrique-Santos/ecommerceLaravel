<?php

namespace App\Livewire\Forms;

use App\Calendar\BusinessDays;
use App\Enums\CouponType;
use App\Models\Coupon;
use App\Support\PriceInput;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

/**
 * Back-office coupon form. Fields keep what the admin typed ("50,00",
 * "2026-12-31") and become domain values after validation. The dates are
 * whole days in Brasília: a coupon "until 31/12" works until 23:59 there.
 */
class CouponForm extends Form
{
    #[Locked]
    public ?int $couponId = null;

    public string $code = '';

    public string $type = 'percentage';

    public string $value = '';

    public string $minimum = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public string $maxUses = '';

    public bool $oncePerCustomer = false;

    public function setCoupon(Coupon $coupon): void
    {
        $this->couponId = $coupon->id;
        $this->code = $coupon->code;
        $this->type = $coupon->type->value;
        $this->value = $coupon->type === CouponType::Percentage ? (string) $coupon->value : PriceInput::fromCents($coupon->value);
        $this->minimum = $coupon->min_subtotal_cents > 0 ? PriceInput::fromCents($coupon->min_subtotal_cents) : '';
        $this->startsOn = self::day($coupon->starts_at);
        $this->endsOn = self::day($coupon->expires_at);
        $this->maxUses = (string) $coupon->max_uses;
        $this->oncePerCustomer = $coupon->once_per_customer;
    }

    public function persist(): Coupon
    {
        $this->code = Coupon::normalizeCode($this->code);
        $this->value = trim($this->value);
        $this->minimum = trim($this->minimum);
        $this->maxUses = trim($this->maxUses);

        $this->validate();

        $coupon = $this->couponId === null ? new Coupon : Coupon::query()->findOrFail($this->couponId);
        $type = CouponType::from($this->type);

        $coupon->fill([
            'code' => $this->code,
            'type' => $type,
            'value' => $type === CouponType::Percentage ? (int) $this->value : PriceInput::toCents($this->value),
            'min_subtotal_cents' => $this->minimum === '' ? 0 : PriceInput::toCents($this->minimum),
            'max_uses' => $this->maxUses === '' ? null : (int) $this->maxUses,
            'once_per_customer' => $this->oncePerCustomer,
        ]);

        // A coupon created elsewhere may start or end in the middle of a day: the
        // time only changes when the day does.
        if ($this->startsOn !== self::day($coupon->starts_at)) {
            $coupon->starts_at = self::date($this->startsOn)?->startOfDay()->setTimezone((string) config('app.timezone'));
        }

        if ($this->endsOn !== self::day($coupon->expires_at)) {
            $coupon->expires_at = self::date($this->endsOn)?->endOfDay()->setTimezone((string) config('app.timezone'));
        }

        $coupon->save();

        return $coupon;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('coupons', 'code')->ignore($this->couponId)],
            'type' => ['required', Rule::enum(CouponType::class)],
            'value' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->type === CouponType::Percentage->value) {
                    if (preg_match('/^\d{1,3}$/', (string) $value) !== 1 || (int) $value < 1 || (int) $value > 100) {
                        $fail('Informe um percentual inteiro de 1 a 100.');
                    }
                } elseif ((PriceInput::toCents((string) $value) ?? 0) < 1) {
                    $fail('Informe um valor válido, por exemplo 50,00.');
                }
            }],
            'minimum' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (PriceInput::toCents((string) $value) === null) {
                    $fail('Informe um valor válido, por exemplo 300,00, ou deixe em branco.');
                }
            }],
            'startsOn' => ['nullable', 'date_format:Y-m-d'],
            'endsOn' => ['bail', 'nullable', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->startsOn !== '' && (string) $value < $this->startsOn) {
                    $fail('O último dia não pode ser antes do primeiro.');
                }
            }],
            'maxUses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'oncePerCustomer' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'code.regex' => 'Use só letras sem acento, números, hífen e sublinhado, sem espaços.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'code' => 'código',
            'type' => 'tipo',
            'value' => 'desconto',
            'minimum' => 'compra mínima',
            'startsOn' => 'primeiro dia',
            'endsOn' => 'último dia',
            'maxUses' => 'limite de usos',
        ];
    }

    private static function date(string $day): ?Carbon
    {
        return $day === '' ? null : Carbon::parse($day, BusinessDays::TIMEZONE);
    }

    private static function day(?CarbonInterface $at): string
    {
        return $at === null ? '' : $at->copy()->setTimezone(BusinessDays::TIMEZONE)->format('Y-m-d');
    }
}
