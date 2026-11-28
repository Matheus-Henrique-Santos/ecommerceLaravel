<?php

namespace App\Orders;

/**
 * Brazilian delivery address, already validated. The zip code is kept in the
 * "00000-000" format and the state as its upper-case two-letter code.
 */
final readonly class ShippingAddress
{
    public const STATES = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA',
        'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    public string $zipCode;

    public string $state;

    public ?string $complement;

    public function __construct(
        string $zipCode,
        public string $street,
        public string $number,
        ?string $complement,
        public string $district,
        public string $city,
        string $state,
    ) {
        $digits = preg_replace('/\D/', '', $zipCode);

        $this->zipCode = substr($digits, 0, 5).'-'.substr($digits, 5, 3);
        $this->state = strtoupper(trim($state));
        $this->complement = ($complement === null || trim($complement) === '') ? null : trim($complement);
    }

    /**
     * Column values for the `orders` table.
     *
     * @return array<string, string|null>
     */
    public function toOrderAttributes(): array
    {
        return [
            'shipping_zip_code' => $this->zipCode,
            'shipping_street' => $this->street,
            'shipping_number' => $this->number,
            'shipping_complement' => $this->complement,
            'shipping_district' => $this->district,
            'shipping_city' => $this->city,
            'shipping_state' => $this->state,
        ];
    }

    /**
     * One-line representation, e.g. "Rua A, 10 - Apto 2 - Centro, Recife/PE - 50000-000".
     */
    public function format(): string
    {
        $line = "{$this->street}, {$this->number}";

        if ($this->complement !== null) {
            $line .= " - {$this->complement}";
        }

        return "{$line} - {$this->district}, {$this->city}/{$this->state} - {$this->zipCode}";
    }
}
