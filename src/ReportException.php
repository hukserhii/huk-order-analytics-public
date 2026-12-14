<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class ReportException extends \DomainException {
    public const TIME_LIMIT = 1;
    public const MEMORY_BUDGET = 2;
    public const MEMORY_HEADROOM = 3;
    public const ORDER_LIMIT = 4;
    public const RESPONSE_LIMIT = 5;
    public const INVALID_RESPONSE = 6;

    public const READ_FAILURE = 7;
    public const REPORT_BUSY = 8;
    public const REPORT_LOCK_UNAVAILABLE = 9;

    public static function readFailure(): self
    {
        return new self(__('Order data could not be read. The report was not generated.', 'huk-order-analytics'), self::READ_FAILURE);
    }

    public function reason(): string
    {
        return match ($this->getCode()) {
            self::TIME_LIMIT => 'TIME_LIMIT',
            self::MEMORY_BUDGET => 'MEMORY_BUDGET',
            self::MEMORY_HEADROOM => 'MEMORY_HEADROOM',
            self::ORDER_LIMIT => 'ORDER_LIMIT',
            self::RESPONSE_LIMIT => 'RESPONSE_LIMIT',
            self::INVALID_RESPONSE => 'INVALID_RESPONSE',
            self::READ_FAILURE => 'READ_FAILURE',
            self::REPORT_BUSY => 'REPORT_BUSY',
            self::REPORT_LOCK_UNAVAILABLE => 'REPORT_LOCK_UNAVAILABLE',
            default => 'REPORT_REJECTED',
        };
    }
}
