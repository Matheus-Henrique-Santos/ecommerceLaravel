<?php

namespace App\Support;

/**
 * Brazilian taxpayer ids (CPF, 11 digits, or CNPJ, 14 digits) checked by
 * their verification digits. Masks are accepted and stripped; sequences of
 * one repeated digit are refused even though their digits add up.
 */
final class TaxId
{
    /**
     * Digits only when the id is a valid CPF or CNPJ, null otherwise.
     */
    public static function normalize(string $value): ?string
    {
        if (preg_match('/^[\d.\-\/\s]+$/', $value) !== 1) {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', $value);

        $valid = match (strlen($digits)) {
            11 => self::validCpf($digits),
            14 => self::validCnpj($digits),
            default => false,
        };

        return $valid ? $digits : null;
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

    private static function validCnpj(string $digits): bool
    {
        if (self::isRepeated($digits)) {
            return false;
        }

        foreach ([12, 13] as $length) {
            $sum = 0;
            $weight = $length - 7;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $digits[$i] * $weight;
                $weight = $weight === 2 ? 9 : $weight - 1;
            }

            $rest = $sum % 11;
            $check = $rest < 2 ? 0 : 11 - $rest;

            if ($check !== (int) $digits[$length]) {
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
