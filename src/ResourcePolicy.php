<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

/** Finite, request-local ceilings for synchronous reports. */
final class ResourcePolicy
{
    private const MIB = 1048576;
    private const PHP_RESERVE = 8 * self::MIB;
    private const CONSERVATIVE_WALL_SECONDS = 20;
    private const ADAPTIVE_WALL_SECONDS = 30;
    private const TIME_RESERVE_SECONDS = 2;
    public const BATCH_SIZE = 100;
    public const CUSTOM_VALUE_LIMIT = 500;

    private function __construct(
        public readonly string $requestedProfile,
        public readonly string $profile,
        public readonly ?string $fallbackReason,
        public readonly ?int $phpMemoryBytes,
        public readonly ?int $phpTimeSeconds,
        public readonly ?int $requestTimeoutSeconds,
        public readonly ?int $initialHeadroomBytes,
        public readonly int $candidateLimit,
        public readonly int $growthLimitBytes,
        public readonly int $wallTimeSeconds,
        public readonly int $projectionLimitBytes
    ) {}

    public static function current(): self
    {
        return self::resolve(
            ini_get('memory_limit'),
            ini_get('max_execution_time'),
            memory_get_usage(true),
            defined('HUK_ORDER_ANALYTICS_RESOURCE_POLICY') ? HUK_ORDER_ANALYTICS_RESOURCE_POLICY : []
        );
    }

    public static function resolve(string|false $memory, string|false $time, int $allocated, mixed $config = []): self
    {
        $memoryBytes = self::memoryBytes($memory);
        $phpSeconds = self::positiveInteger(trim((string) $time, " \n\r\t\v\0"));
        $options = is_array($config) ? $config : [];
        $requested = $options['profile'] ?? 'adaptive';
        $timeout = $options['request_timeout_seconds'] ?? null;
        $validTimeout = is_int($timeout) && $timeout >= 1 && $timeout <= 300;
        $invalid = !is_array($config) || array_diff_key($options, ['profile' => true, 'request_timeout_seconds' => true])
            || !in_array($requested, ['conservative', 'adaptive', 'extended'], true)
            || (array_key_exists('profile', $options) && $options['profile'] === null)
            || ($timeout !== null && !$validTimeout);
        // Raised Extended ceilings require proven cross-worker admission in Phase 4.5.4B.
        $profile = $invalid || $requested === 'conservative' ? 'conservative' : 'adaptive';
        $fallback = $invalid ? 'invalid_configuration' : ($requested === 'extended' ? 'extended_pending_concurrency' : null);
        $timeout = $validTimeout ? $timeout : null;
        $headroom = $memoryBytes === null ? null : max(0, $memoryBytes - $allocated - self::PHP_RESERVE);
        $reduced = $profile === 'conservative' || $headroom === null;
        $wall = $profile === 'conservative' ? self::CONSERVATIVE_WALL_SECONDS : self::ADAPTIVE_WALL_SECONDS;
        // Reserve two seconds for PHP bootstrap, finalization and delivery. This is a margin, not a transport guarantee.
        foreach ([$phpSeconds, $timeout] as $bound) {
            if ($bound !== null) {
                $wall = min($wall, max(0, $bound - self::TIME_RESERVE_SECONDS));
            }
        }

        return new self(
            in_array($requested, ['conservative', 'adaptive', 'extended'], true) ? $requested : 'unknown',
            $profile,
            $fallback,
            $memoryBytes,
            $phpSeconds,
            $timeout,
            $headroom,
            $reduced ? 2500 : 10000,
            min(($reduced ? 64 : 256) * self::MIB, intdiv($headroom ?? 128 * self::MIB, 2)),
            $wall,
            min(10485248, intdiv($headroom ?? ($profile === 'conservative' ? 16 : 32) * self::MIB, 4))
        );
    }

    public function canReserve(int $allocated, int $bytes = 0): bool
    {
        return $this->phpMemoryBytes === null
            || $allocated <= $this->phpMemoryBytes - self::PHP_RESERVE - $bytes;
    }

    public function diagnostics(): array
    {
        return [
            'requested_profile' => $this->requestedProfile,
            'effective_profile' => $this->profile,
            'fallback_reason' => $this->fallbackReason,
            'initial_php_headroom_bytes' => $this->initialHeadroomBytes,
            'effective_php_memory_limit_bytes' => $this->phpMemoryBytes,
            'effective_php_execution_limit_seconds' => $this->phpTimeSeconds,
            'configured_request_timeout_seconds' => $this->requestTimeoutSeconds,
            'candidate_limit' => $this->candidateLimit,
            'batch_size' => self::BATCH_SIZE,
            'wall_time_budget_seconds' => $this->wallTimeSeconds,
            'custom_values_per_dimension_limit' => self::CUSTOM_VALUE_LIMIT,
            'json_projection_limit_bytes' => $this->projectionLimitBytes,
        ];
    }

    private static function positiveInteger(string $value): ?int
    {
        if (!preg_match('/^[0-9]+$/D', $value)) {
            return null;
        }
        $number = (int) $value;
        return $number > 0 && (string) $number === ltrim($value, '0') ? $number : null;
    }

    private static function memoryBytes(string|false $value): ?int
    {
        if (!preg_match('/^([0-9]+)([KMG]?)$/iD', trim((string) $value, " \n\r\t\v\0"), $parts)) {
            return null;
        }
        $number = self::positiveInteger($parts[1]);
        $scale = match (strtoupper($parts[2])) {
            'K' => 1024,
            'M' => self::MIB,
            'G' => 1024 * self::MIB,
            default => 1,
        };
        return $number !== null && $number <= intdiv(PHP_INT_MAX, $scale) ? $number * $scale : null;
    }
}
