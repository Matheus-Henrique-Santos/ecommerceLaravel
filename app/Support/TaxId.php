<?php

namespace App\Support;

/**
 * Brazilian taxpayer ids checked by their verification digits: CPF (11
 * digits) or CNPJ (14 characters, of which the first 12 may be letters since
 * July 2026, IN RFB 2.229/2024). Masks and lower case are accepted; sequences
 * of one repeated digit are refused even though their digits add up.
 */
final class TaxId
{
    /**
     * Without mask and in upper case when the id is valid, null otherwise.
     */
    public static function normalize(string $value): ?string
    {
        $id = strtoupper((string) preg_replace('/[.\-\/\s]/', '', $value));

        $valid = match (1) {
            preg_match('/^\d{11}$/D', $id) => self::validCpf($id),
            preg_match('/^[0-9A-Z]{12}\d{2}$/D', $id) => self::validCnpj($id),
            default => false,
        };

        return $valid ? $id : null;
    }

    /**
     * 000.000.000-00 or 00.000.000/0000-00; anything else is returned as given.
     */
    public static function format(string $digits): string
    {
        return match (strlen($digits)) {
            11 => vsprintf('%s.%s.%s-%s', [substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 3), substr($digits, 9)]),
            14 => vsprintf('%s.%s.%s/%s-%s', [substr($digits, 0, 2), substr($digits, 2, 3), substr($digits, 5, 3), substr($digits, 8, 4), substr($digits, 12)]),
            default => $digits,
        };
    }

    private static function validCpf(string $digits): bool
    {
        if (self::isRepeated($digits)) {
            return false;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $digits[$i] * ($length + 1 - $i);
            }

            $check = ($sum * 10) % 11 % 10;

            if ($check !== (int) $digits[$length]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Each character is worth its ASCII code minus 48, so digits keep their
     * own value and "A" is 17.
     */
    private static function validCnpj(string $id): bool
    {
        if (self::isRepeated($id)) {
            return false;
        }

        foreach ([12, 13] as $length) {
            $sum = 0;
            $weight = $length - 7;
            for ($i = 0; $i < $length; $i++) {
                $sum += (ord($id[$i]) - 48) * $weight;
                $weight = $weight === 2 ? 9 : $weight - 1;
            }

            $rest = $sum % 11;
            $check = $rest < 2 ? 0 : 11 - $rest;

            if ($check !== (int) $id[$length]) {
                return false;
            }
        }

        return true;
    }

    private static function isRepeated(string $digits): bool
    {
        return str_repeat($digits[0], strlen($digits)) === $digits;
    }
}
