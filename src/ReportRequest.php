<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class ReportRequest
{
    public static function periods(\DateTimeImmutable $now): array
    {
        $today = $now->setTime(0, 0);
        $ranges = [
            'today' => [$today, $today], 'yesterday' => [$today->modify('-1 day'), $today->modify('-1 day')],
            '7' => [$today->modify('-6 days'), $today], '30' => [$today->modify('-29 days'), $today],
            '90' => [$today->modify('-89 days'), $today], 'month' => [$today->modify('first day of this month'), $today],
            'previous_month' => [$today->modify('first day of previous month'), $today->modify('last day of previous month')],
            'year' => [$today->setDate((int) $today->format('Y'), 1, 1), $today],
        ];
        return array_map(static fn(array $pair): array => array_map(static fn(\DateTimeImmutable $date): string => $date->format('Y-m-d'), $pair), $ranges);
    }
    public static function parse(array $input, array $registered, \DateTimeImmutable $now): array
    {
        $preset = $input['preset'] ?? '30';
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!is_string($preset)) { throw new ReportException(__('Invalid date range.', 'huk-order-analytics')); }
        $periods = self::periods($now);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if ($preset !== 'custom' && !isset($periods[$preset])) { throw new ReportException(__('Unknown date range.', 'huk-order-analytics')); }
        [$start, $end] = $preset === 'custom' ? [$input['start'] ?? '', $input['end'] ?? ''] : $periods[$preset];
        $first = self::date($start, $now->getTimezone()); $last = self::date($end, $now->getTimezone());
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if ($last < $first || $last > $now->setTime(0, 0)) { throw new ReportException(__('Check the date range. Future dates are unavailable.', 'huk-order-analytics')); }
        $available = self::statuses($registered);
        $statuses = $input['statuses'] ?? array_keys($available);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!is_array($statuses) || count($statuses) < 1 || count($statuses) > count($available)) { throw new ReportException(__('Select order statuses.', 'huk-order-analytics')); }
        foreach ($statuses as $status) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            if (!is_string($status) || !array_key_exists($status, $available)) { throw new ReportException(__('Unknown order status.', 'huk-order-analytics')); }
        }
        $source = $input['source'] ?? ''; $channel = $input['channel'] ?? '';
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!AttributionClassifier::validFilter($source, AttributionClassifier::SOURCES)) { throw new ReportException(__('Unknown source.', 'huk-order-analytics')); }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!AttributionClassifier::validFilter($channel, AttributionClassifier::CHANNELS)) { throw new ReportException(__('Unknown channel.', 'huk-order-analytics')); }
        $device = $input['device'] ?? '';
        if (!is_string($device) || ($device !== '' && !isset(DeviceType::LABELS[$device]))) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('Unknown device type.', 'huk-order-analytics'));
        }
        $utm = [];
        foreach (CampaignLabel::FIELDS as $field) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || ($value !== '' && !CampaignLabel::valid($value))) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
                throw new ReportException(__('Invalid UTM filter. Select a value from the list.', 'huk-order-analytics'));
            }
            $utm[$field] = $value;
        }
        return $utm + ['period' => [$start, $end], 'device' => $device, 'start' => $first->getTimestamp(), 'end' => $last->modify('+1 day')->getTimestamp() - 1,
            'statuses' => array_values(array_unique($statuses)), 'source' => $source, 'channel' => $channel];
    }
    public static function statuses(array $registered): array
    {
        $available = [];
        foreach ($registered as $key => $label) {
            $available[str_starts_with($key, 'wc-') ? substr($key, 3) : $key] = $label;
        }
        return $available;
    }
    private static function date(mixed $value, \DateTimeZone $zone): \DateTimeImmutable
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!is_string($value) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) { throw new ReportException(__('Invalid date.', 'huk-order-analytics')); }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (!$date || $date->format('Y-m-d') !== $value) { throw new ReportException(__('Invalid date.', 'huk-order-analytics')); }
        return $date;
    }
}
