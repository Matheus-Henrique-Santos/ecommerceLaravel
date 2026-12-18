<?php

namespace App\Livewire\Forms;

use App\Orders\ShippingAddress;
use App\Payments\PaymentGateway;
use App\Rules\TaxIdRule;
use App\Support\TaxId;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Delivery address typed at checkout. Customer name and e-mail come from the
 * signed-in account, so they are not part of the form. The payer's CPF/CNPJ
 * is asked only when the payment gateway needs it (boleto).
 */
class CheckoutForm extends Form
{
    public string $zipCode = '';

    public string $street = '';

    public string $number = '';

    public string $complement = '';

    public string $district = '';

    public string $city = '';

    public string $state = '';

    public string $document = '';

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'zipCode' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'street' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:255'],
            'district' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', Rule::in(ShippingAddress::STATES)],
            'document' => self::requiresDocument()
                ? ['required', 'string', 'max:20', new TaxIdRule]
                : ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'zipCode' => 'CEP',
            'street' => 'endereço',
            'number' => 'número',
            'complement' => 'complemento',
            'district' => 'bairro',
            'city' => 'cidade',
            'state' => 'estado',
            'document' => 'CPF ou CNPJ',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'zipCode.regex' => 'Informe o CEP no formato 00000-000.',
            'state.in' => 'Selecione um estado válido.',
        ];
    }

    public static function requiresDocument(): bool
    {
        return app(PaymentGateway::class)->requiresPayerDocument();
    }

    /**
     * The payer's CPF/CNPJ without mask, or null when the gateway does not need
     * it. Call after toAddress(), which validates the whole form.
     */
    public function payerDocument(): ?string
    {
        return self::requiresDocument() ? TaxId::normalize($this->document) : null;
    }

    public function toAddress(): ShippingAddress
    {
        $this->state = strtoupper(trim($this->state));

        $this->validate();

        return new ShippingAddress(
            zipCode: $this->zipCode,
            street: trim($this->street),
            number: trim($this->number),
            complement: $this->complement,
            district: trim($this->district),
            city: trim($this->city),
            state: $this->state,
        );
    }
}
