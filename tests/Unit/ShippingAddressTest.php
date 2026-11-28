<?php

use App\Orders\ShippingAddress;

function shippingAddress(array $overrides = []): ShippingAddress
{
    return new ShippingAddress(...array_merge([
        'zipCode' => '50030230',
        'street' => 'Rua da Aurora',
        'number' => '100',
        'complement' => 'Apto 12',
        'district' => 'Boa Vista',
        'city' => 'Recife',
        'state' => 'pe',
    ], $overrides));
}

it('normalizes the zip code and the state', function () {
    $address = shippingAddress();

    expect($address->zipCode)->toBe('50030-230')
        ->and($address->state)->toBe('PE');
});

it('treats a blank complement as missing', function () {
    expect(shippingAddress(['complement' => '   '])->complement)->toBeNull();
});

it('formats the address in a single line', function () {
    expect(shippingAddress()->format())->toBe('Rua da Aurora, 100 - Apto 12 - Boa Vista, Recife/PE - 50030-230')
        ->and(shippingAddress(['complement' => null])->format())->toBe('Rua da Aurora, 100 - Boa Vista, Recife/PE - 50030-230');
});

it('maps to the order columns', function () {
    expect(shippingAddress()->toOrderAttributes())->toBe([
        'shipping_zip_code' => '50030-230',
        'shipping_street' => 'Rua da Aurora',
        'shipping_number' => '100',
        'shipping_complement' => 'Apto 12',
        'shipping_district' => 'Boa Vista',
        'shipping_city' => 'Recife',
        'shipping_state' => 'PE',
    ]);
});
