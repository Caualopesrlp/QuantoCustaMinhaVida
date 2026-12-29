<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    /**
     * Converte entrada monetária (ex: "1.011,25", "1011.25", 1011.25, "R$ 30,00") para centavos (int).
     */
    public static function toCents(int|float|string $value): int
    {
        if (is_int($value)) {
            return $value * 100;
        }

        if (is_float($value)) {
            return (int) round($value * 100);
        }

        $clean = preg_replace('/\s+/u', '', str_ireplace('R$', '', trim($value)));

        if ($clean === null) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }

        if ($clean === '') {
            return 0;
        }

        $sign = '';
        if (str_starts_with($clean, '-') || str_starts_with($clean, '+')) {
            $sign = str_starts_with($clean, '-') ? '-' : '';
            $clean = substr($clean, 1);
        }

        if (! preg_match('/^\d+(?:[.,]\d+)*$/', $clean)) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }

        $commaPosition = strrpos($clean, ',');
        $dotPosition = strrpos($clean, '.');

        if ($commaPosition !== false && $dotPosition !== false) {
            $decimalSeparator = $commaPosition > $dotPosition ? ',' : '.';
            $groupSeparator = $decimalSeparator === ',' ? '.' : ',';
            [$integer, $fraction] = explode($decimalSeparator, $clean);

            if (! self::hasValidGrouping($integer, $groupSeparator) || strlen($fraction) > 2) {
                throw new InvalidArgumentException('Valor monetário inválido.');
            }

            $integer = str_replace($groupSeparator, '', $integer);
        } elseif ($commaPosition !== false || $dotPosition !== false) {
            $separator = $commaPosition !== false ? ',' : '.';
            $parts = explode($separator, $clean);

            if (count($parts) === 1) {
                $integer = $parts[0];
                $fraction = '';
            } elseif (count($parts) === 2 && strlen($parts[1]) <= 2) {
                [$integer, $fraction] = $parts;
            } elseif (count($parts) === 2 && strlen($parts[1]) === 3 && self::hasValidGrouping($clean, $separator)) {
                $integer = str_replace($separator, '', $clean);
                $fraction = '';
            } else {
                $fraction = array_pop($parts);
                $integerParts = $parts;

                if (strlen($fraction) <= 2 && self::hasValidGrouping(implode($separator, $integerParts), $separator)) {
                    $integer = implode('', $integerParts);
                } elseif (strlen($fraction) === 3 && self::hasValidGrouping($clean, $separator)) {
                    $integer = str_replace($separator, '', $clean);
                    $fraction = '';
                } else {
                    throw new InvalidArgumentException('Valor monetário inválido.');
                }
            }
        } else {
            $integer = $clean;
            $fraction = '';
        }

        if (! ctype_digit($integer) || ($fraction !== '' && ! ctype_digit($fraction))) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }

        $cents = ((int) $integer * 100) + (int) str_pad($fraction, 2, '0');

        return (int) ($sign === '-' ? -$cents : $cents);
    }

    private static function hasValidGrouping(string $value, string $separator): bool
    {
        $groups = explode($separator, $value);

        if (count($groups) === 1) {
            return ctype_digit($groups[0]);
        }

        if (! ctype_digit($groups[0]) || strlen($groups[0]) > 3) {
            return false;
        }

        foreach (array_slice($groups, 1) as $group) {
            if (strlen($group) !== 3 || ! ctype_digit($group)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Formata centavos (int) para string BRL (ex: "R$ 1.011,25" ou "-R$ 499,65").
     */
    public static function format(int $cents, bool $withSymbol = true): string
    {
        $isNegative = $cents < 0;
        $abs = abs($cents) / 100;
        $formatted = number_format($abs, 2, ',', '.');

        if (! $withSymbol) {
            return ($isNegative ? '-' : '').$formatted;
        }

        return ($isNegative ? '-R$ ' : 'R$ ').$formatted;
    }

    /**
     * Converte centavos para decimal (ex: 101125 -> "1011.25") útil para inputs numéricos.
     */
    public static function toDecimalString(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
