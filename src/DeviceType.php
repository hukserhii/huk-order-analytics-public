<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class DeviceType
{
    // Stable keys and legacy CSV labels. Localized labels are resolved only for display.
    public const LABELS = [
        'mobile' => 'Мобільний', 'desktop' => 'Комп’ютер', 'tablet' => 'Планшет', 'unknown' => 'Невідомий',
    ];

    public static function labels(): array
    {
        return array_replace(self::LABELS, [
            'mobile' => __('Mobile', 'huk-order-analytics'),
            'desktop' => __('Desktop', 'huk-order-analytics'),
            'tablet' => __('Tablet', 'huk-order-analytics'),
            'unknown' => __('Unknown device', 'huk-order-analytics'),
        ]);
    }

    public static function normalize(array $values): string
    {
        if ($values === []) { return 'unknown'; }
        $device = null;
        foreach ($values as $value) {
            if (!is_string($value) || strlen($value) > 32 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                return 'unknown';
            }
            $next = strtolower(trim($value, " \n\r\t\v\0"));
            if (!isset(self::LABELS[$next]) || ($device !== null && $device !== $next)) {
                return 'unknown';
            }
            $device = $next;
        }
        return $device;
    }
}
