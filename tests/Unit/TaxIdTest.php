<?php

use App\Support\TaxId;

it('accepts valid CPFs and CNPJs with or without mask', function (string $input, string $digits) {
    expect(TaxId::normalize($input))->toBe($digits);
})->with([
    ['529.982.247-25', '52998224725'],
    ['39053344705', '39053344705'],
    ['11.444.777/0001-61', '11444777000161'],
    ['11222333000181', '11222333000181'],
    'letters, example from Receita Federal' => ['12.ABC.345/01DE-35', '12ABC34501DE35'],
    'letters in lower case' => ['12abc34501de35', '12ABC34501DE35'],
    'one letter near the end' => ['00000000E08G12', '00000000E08G12'],
    'letters first' => ['AA.345.678/000A-29', 'AA345678000A29'],
]);

it('refuses wrong digits, repeated digits, other lengths and misplaced letters', function (string $input) {
    expect(TaxId::normalize($input))->toBeNull();
})->with(['529.982.247-24', '111.111.111-11', '00000000000000', '11.444.777/0001-62', '1234567890', 'abc.def.ghi-jk', '529982247-25x', '', '5299822472A', '12ABC34501DE36', '12ABD34501DE35', '12ABC34501DE3A', '12ÁBC34501DE35', '12#ABC34501DE35']);

it('formats digits as CPF or CNPJ', function () {
    expect(TaxId::format('52998224725'))->toBe('529.982.247-25')
        ->and(TaxId::format('11444777000161'))->toBe('11.444.777/0001-61')
        ->and(TaxId::format('12ABC34501DE35'))->toBe('12.ABC.345/01DE-35');
});
