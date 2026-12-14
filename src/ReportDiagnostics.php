<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class ReportDiagnostics
{
    public static function isAvailable(): bool
    {
        return defined('HUK_ORDER_ANALYTICS_DEBUG') && HUK_ORDER_ANALYTICS_DEBUG === true
            // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers manage_woocommerce; diagnostics additionally require manage_options and explicit debug mode.
            && current_user_can('manage_woocommerce') && current_user_can('manage_options');
    }

    private int $started;
    private int $queries;
    private array $initial;
    public ?array $buildBaseline = null;
    public ?ResourcePolicy $resourcePolicy = null;
    public string $stage = 'validation';
    public ?int $candidates = null;
    public int $processed = 0;
    public ?float $idsMs = null;
    public float $classificationMs = 0;
    public float $aggregationMs = 0;
    public ?float $sortMs = null;
    public ?float $jsonMs = null;
    public ?int $responseBytes = null;
    public array $batches = [];

    public function __construct()
    {
        $this->started = hrtime(true);
        $this->queries = (int) ($GLOBALS['wpdb']->num_queries ?? 0);
        $this->initial = self::memory();
    }

    public static function elapsed(int $start): float
    {
        return (hrtime(true) - $start) / 1000000;
    }

    public static function memory(): array
    {
        return [
            'used_bytes' => memory_get_usage(false),
            'allocated_bytes' => memory_get_usage(true),
            'request_peak_used_bytes' => memory_get_peak_usage(false),
            'request_peak_allocated_bytes' => memory_get_peak_usage(true),
        ];
    }

    private static function limit(string $value): ?string
    {
        $value = trim($value, " \n\r\t\v\0");
        return preg_match('/^(?:-1|[0-9]{1,19}[KMG]?)$/iD', $value) ? $value : null;
    }

    public function result(?string $reason): array
    {
        $current = self::memory();
        return [
            'php_memory_limit' => self::limit((string) ini_get('memory_limit')),
            'php_max_execution_time_seconds' => (int) ini_get('max_execution_time'),
            'wp_memory_limit' => defined('WP_MEMORY_LIMIT') ? self::limit((string) WP_MEMORY_LIMIT) : null,
            'wp_max_memory_limit' => defined('WP_MAX_MEMORY_LIMIT') ? self::limit((string) WP_MAX_MEMORY_LIMIT) : null,
            'initial_memory' => $this->initial,
            'build_baseline_memory' => $this->buildBaseline,
            'plugin_used_growth_budget_bytes' => $this->resourcePolicy?->growthLimitBytes,
            'resource_policy' => $this->resourcePolicy?->diagnostics(),
            'current_memory' => $current,
            'build_used_growth_bytes' => $this->buildBaseline === null ? null : $current['used_bytes'] - $this->buildBaseline['used_bytes'],
            'build_allocated_growth_bytes' => $this->buildBaseline === null ? null : $current['allocated_bytes'] - $this->buildBaseline['allocated_bytes'],
            'ids_ms' => $this->idsMs,
            'candidate_count' => $this->candidates,
            'processed_count' => $this->processed,
            'batch_count' => count($this->batches),
            'batches' => $this->batches,
            'sql_query_count' => (int) ($GLOBALS['wpdb']->num_queries ?? 0) - $this->queries,
            'external_object_cache' => function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache(),
            'classification_ms' => round($this->classificationMs, 3),
            'aggregation_ms' => round($this->aggregationMs, 3),
            'sort_ms' => $this->sortMs,
            'json_preflight_ms' => $this->jsonMs,
            'report_projection_bytes' => $this->responseBytes,
            'total_ms' => round(self::elapsed($this->started), 3),
            'stage' => $this->stage,
            'failure_reason' => $reason,
        ];
    }
}
