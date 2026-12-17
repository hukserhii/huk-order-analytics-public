<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

/** Request-owned advisory lock for one WordPress site. */
final class ReportLock
{
    /** @param resource $handle */
    private function __construct(private $handle) {}

    public static function acquire(): self
    {
        if (defined('HUK_ORDER_ANALYTICS_LOCK_DIRECTORY')) {
            $directory = HUK_ORDER_ANALYTICS_LOCK_DIRECTORY;
            if (!is_string($directory) || !path_is_absolute($directory)) {
                throw self::unavailable();
            }
        } else {
            // Resolve only the upload base; monthly upload folders must not split the lock.
            $uploads = wp_upload_dir(null, false);
            $base = $uploads['basedir'] ?? null;
            if (!empty($uploads['error']) || !is_string($base) || !path_is_absolute($base)) {
                throw self::unavailable();
            }
            $directory = trailingslashit($base) . 'huk-order-analytics';
            if (!is_dir($directory) && !wp_mkdir_p($directory) && !is_dir($directory)) {
                throw self::unavailable();
            }
        }
        $directory = realpath($directory);
        if ($directory === false || !is_dir($directory) || !wp_is_writable($directory)) {
            throw self::unavailable();
        }

        $path = $directory . '/.hukoa-report-' . get_current_blog_id() . '.lock';
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw self::unavailable();
        }

        // Keep the empty file in place. Unlinking it could let another request lock a different inode.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- A native local file handle is required for atomic nonblocking flock; WP Filesystem transports cannot provide this contract. Expected open failures are checked and fail closed.
        $handle = @fopen($path, 'c+b');
        if ($handle === false) {
            throw self::unavailable();
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Expected OS lock failure is converted into REPORT_BUSY or REPORT_LOCK_UNAVAILABLE; no warning may corrupt JSON.
        if (!@flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A native local file handle is required for atomic nonblocking flock; WP Filesystem transports cannot provide this contract.
            fclose($handle);
            if ($wouldBlock) {
                throw new ReportException(
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
                    __('Another analytics report is running. Try again after it finishes.', 'huk-order-analytics'),
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
                    ReportException::REPORT_BUSY
                );
            }
            throw self::unavailable();
        }

        return new self($handle);
    }

    public function release(): void
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A native local file handle is required for atomic nonblocking flock; WP Filesystem transports cannot provide this contract.
        fclose($this->handle);
    }

    private static function unavailable(): ReportException
    {
        return new ReportException(
            __('The report could not be started safely. Contact an administrator.', 'huk-order-analytics'),
            ReportException::REPORT_LOCK_UNAVAILABLE
        );
    }
}
