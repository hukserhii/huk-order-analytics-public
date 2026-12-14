<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class Decimal
{
    public const SCALE = 1000000;
    public static function parse(mixed $value): int
    {
        // WooCommerce refund getters may return float; bound precision loss upstream.
        if (is_float($value)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            if (!is_finite($value) || abs($value) > 1000000000) { throw new ReportException(__('The amount is outside the API’s safe precision range.', 'huk-order-analytics')); }
            $value = sprintf('%.6F', $value);
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!is_string($value) && !is_int($value)) { throw new ReportException(__('Invalid financial data.', 'huk-order-analytics')); }
        if (!preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,6}))?$/D', (string) $value, $parts)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('Invalid financial data.', 'huk-order-analytics'));
        }
        $result = (int) $parts[2] * self::SCALE + (int) str_pad($parts[3] ?? '', 6, '0');
        return ($parts[1] ?? '') === '-' ? -$result : $result;
    }
    public static function add(int $left, int $right): int
    {
        if (($right > 0 && $left > PHP_INT_MAX - $right) || ($right < 0 && $left < -PHP_INT_MAX - $right)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('The total is outside the safe numeric range.', 'huk-order-analytics'));
        }
        return $left + $right;
    }
    public static function format(int $value, int $precision = 2, int $count = 1): string
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if ($count < 1 || $precision < 0 || $precision > 6 || $value === PHP_INT_MIN) { throw new ReportException(__('Invalid calculation.', 'huk-order-analytics')); }
        $denominator = (10 ** (6 - $precision)) * $count;
        $negative = $value < 0; $absolute = $negative ? -$value : $value;
        $rounded = intdiv($absolute, $denominator);
        if ($absolute % $denominator >= intdiv($denominator, 2) + ($denominator % 2)) { ++$rounded; }
        $digits = str_pad((string) $rounded, $precision + 1, '0', STR_PAD_LEFT);
        $text = $precision ? substr($digits, 0, -$precision) . '.' . substr($digits, -$precision) : $digits;
        return ($negative && $rounded > 0 ? '-' : '') . $text;
    }
}
