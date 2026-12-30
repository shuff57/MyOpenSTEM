<?php

namespace IMathAS\assessment;

final class DecimalComparison
{
    // Decimal text means a signed integer times 10^(-places). Preserve every
    // digit of a student's reading, even if the corresponding float is zero.
    private static function decimalTerms($value): ?array
    {
        $text = is_float($value) ? json_encode($value) : (string)$value;
        if (strlen($text) > 4096 || !is_numeric($text)
            || !preg_match('/^([+-]?)(\d*)(?:\.(\d*))?(?:[eE]([+-]?\d+))?$/D', $text, $m)) {
            return null;
        }
        $fraction = $m[3] ?? '';
        $digits = ltrim($m[2].$fraction, '0');
        $short = rtrim($digits, '0');
        $places = strlen($fraction) - (int)($m[4] ?? 0) - (strlen($digits) - strlen($short));
        if (strlen($short) > 256 || abs($places) > 1024) return null;
        return [$short === '' ? '0' : $short, $places, $m[1] === '-' ? -1 : 1];
    }

    // A stable lookup key for equal decimal values, including alternative
    // exponents and signed zero. Keep adjacent readings distinct at any scale.
    public static function canonicalKey(string $value): ?string
    {
        $terms = self::decimalTerms($value);
        if ($terms === null) return null;
        [$digits, $places, $sign] = $terms;
        if ($digits === '0') return '0';
        return ($sign < 0 ? '-' : '+').$digits.'e'.(-$places);
    }

    // Compare n/d to a terminating decimal or an exact p/q by cross
    // multiplication. Never use the browser's rounded approximation.
    public static function fractionOrDecimal(string $input, $key): bool
    {
        if (strlen($input) > 1024 || (!is_string($key) && !is_int($key) && !is_float($key))) return false;
        $value = strtr($input, ['−'=>'-', '⁄'=>'/', '∕'=>'/', '÷'=>'/', '（'=>'(', '）'=>')']);
        $divisor = 1;
        if (is_string($key) && preg_match('~^(-?[0-9]{1,10})/([1-9][0-9]{0,9})$~D', $key, $terms)) {
            [, $key, $divisor] = $terms;
            // A leading minus applies to the complete mixed number.
            if (preg_match('~^\h*([+-]?)([1-9]\d{0,7})\h+([1-9]\d{0,7})\h*/\h*([1-9]\d{0,7})\h*$~uD', $value, $mixed)) {
                if ($mixed[3] >= $mixed[4]) return false;
                $value = $mixed[1].($mixed[2] * $mixed[4] + $mixed[3]).'/'.$mixed[4];
            }
        }
        if (preg_match('/[0-9.]\h+[0-9.]/u', $value)) return false;
        $value = preg_replace('/\h+/u', '', $value);
        if ($value === null || $value === '') return false;
        if (preg_match('/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)$/D', $value))
            return self::within($value, $key, '0', [$divisor=>1]) === true;
        $integer = '(?:[+-]?[0-9]+|[+-]?\([0-9]+\)|\([+-][0-9]+\))';
        $ratio = '~^('.$integer.')/('.$integer.')$~D';
        $negative = false;
        if (!preg_match($ratio, $value, $parts)) {
            if (!preg_match('/^([+-]?)\((.+)\)$/D', $value, $group) ||
                !preg_match($ratio, $group[2], $parts)) return false;
            $negative = $group[1] === '-';
        }
        $numerator = ltrim(trim($parts[1], '()+-'), '0');
        $denominator = ltrim(trim($parts[2], '()+-'), '0');
        if ($denominator === '') return false;
        $terms = self::decimalTerms($key);
        if ($terms === null) return false;
        [$digits, $places, $sign] = $terms;
        if ($digits === '0' || $numerator === '') return $digits === '0' && $numerator === '';
        foreach ([$parts[1], $parts[2]] as $factor) {
            if (str_contains($factor, '-')) $negative = !$negative;
        }
        if ($negative !== ($sign === -1)) return false;
        return self::within($numerator, $denominator, '0', [$divisor=>1], [$digits.'e'.(-$places)=>1]) === true;
    }

    // Native numeric controls normally use floats. Keep a validated decimal
    // string if a conversion or the interpreter's display precision would
    // change the teacher's value, including a tolerance just below a boundary.
    public static function authored($value): string|float|null
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) ||
            (is_float($value) && !is_finite($value))) return null;
        $text = is_float($value) ? json_encode($value) : trim((string)$value);
        $id = self::canonicalKey($text);
        $float = (float)$text;
        if ($id === null || !is_finite($float) || ($id !== '0' && $float == 0)) return null;
        return $id === self::canonicalKey((string)$float) ? $float : $text;
    }

    // Compare |given - key| <= tolerance. Scored number fields specify the
    // tolerance in the key's units. The conditional macro compares in base
    // units. Keep individual scale factors so km/h and cm^3 stay exact.
    // Null means an author value has no supported decimal representation.
    public static function within($given, $key, $tolerance, array $givenScales = [],
                                  array $keyScales = [], bool $baseTolerance = false): ?bool
    {
        // A calculated tolerance (e.g. 0.3 - 0.2) can differ from its
        // displayed decimal by a couple of binary rounding steps. Match
        // that display only for this small difference on the author side.
        // Never round a student's response or a literal decimal string.
        if (is_float($tolerance) && is_finite($tolerance)) {
            $displayed = (string)$tolerance;
            if (abs((float)$displayed - $tolerance) <= abs($tolerance) * (2 * PHP_FLOAT_EPSILON)) {
                $tolerance = $displayed;
            }
        }
        $digits = $places = $factors = [];
        foreach (['key' => $key, 'limit' => $tolerance, 'given' => $given] as $name => $value) {
            $terms = self::decimalTerms($value);
            if ($terms === null) return $name === 'given' ? false : null;
            [$digits[$name], $places[$name], $factors[$name]] = $terms;
        }

        // Cancel identical scales before multiplying. All catalog constants
        // are positive decimals. Keep the multiplier small enough for one
        // digit product and its carry, irrespective of the response length.
        foreach ($givenScales + $keyScales as $scale => $_) {
            $powers = ['given' => $givenScales[$scale] ?? 0, 'key' => $keyScales[$scale] ?? 0];
            $powers['limit'] = $baseTolerance && $digits['limit'] !== '0' ? 0 : $powers['key'];
            $common = min($powers);
            if ($common === max($powers)) continue;
            $terms = self::decimalTerms($scale);
            if ($terms === null || $terms[0] > intdiv(PHP_INT_MAX, 10)) return null;
            [$multiplier, $shift] = $terms;
            $multiplier = (int)$multiplier;
            foreach ($powers as $name => $power) {
                $power -= $common;
                if (!$power) continue;
                $places[$name] += $shift * $power;
                if (abs($places[$name]) > 4096) return false;
                if ($multiplier === 1 || $digits[$name] === '0') continue;
                for ($j = 0; $j < $power; $j++) {
                    $carry = 0;
                    $product = '';
                    for ($i = strlen($digits[$name]) - 1; $i >= 0; $i--) {
                        $carry += $digits[$name][$i] * $multiplier;
                        $product .= $carry % 10;
                        $carry = intdiv($carry, 10);
                    }
                    $digits[$name] = ($carry ?: '').strrev($product);
                    if (strlen($digits[$name]) > 2048) return false;
                }
            }
        }
        $precision = max($places);
        foreach ($digits as $i => $number) {
            $digits[$i] = strrev($number.str_repeat('0', $precision - $places[$i]));
        }

        // Both tolerance + (given - key) and tolerance - (given - key)
        // must be nonnegative. Carry each column from the right, rounding
        // toward negative infinity so even a one-digit shortfall survives.
        $lower = $upper = 0;
        $length = max(array_map('strlen', $digits));
        for ($i = 0; $i < $length; $i++) {
            $difference = ($digits['given'][$i] ?? 0) * $factors['given'] - ($digits['key'][$i] ?? 0) * $factors['key'];
            $margin = ($digits['limit'][$i] ?? 0) * $factors['limit'];
            $lower += $margin + $difference;
            $upper += $margin - $difference;
            $lower = intdiv($lower, 10) - (int)($lower % 10 < 0);
            $upper = intdiv($upper, 10) - (int)($upper % 10 < 0);
        }
        return $lower >= 0 && $upper >= 0;
    }
}
