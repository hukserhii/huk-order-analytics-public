<?php
declare(strict_types=1);

namespace HUK\OrderAnalytics;

/** WordPress AJAX entry point for the admin report. */
final class ReportController {
	public const ACTION = 'huk_order_analytics_report';

	public function __construct( private readonly OrderReader $reader = new WooOrderReader() ) {}

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'report' ) );
	}

	public function report(): void {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this store-management capability; authorization is verified before all reads.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __('You do not have permission to access this report.', 'huk-order-analytics') ), 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- String shape is checked before unslashing, sanitizing and verifying the nonce on the following line, before any order read.
		$nonce = $_POST['_ajax_nonce'] ?? null;
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::ACTION ) ) {
			wp_send_json_error( array( 'message' => __('Your session has expired. Reload the page.', 'huk-order-analytics') ), 403 );
			return;
		}

		$request_started = hrtime( true );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only literal string 1 enables diagnostics, additionally gated by debug mode and both administrative capabilities.
		$diagnostics = ( $_POST['huk_order_analytics_diagnostics'] ?? null ) === '1' && ReportDiagnostics::isAvailable()
			? new ReportDiagnostics() : null;
		$lock = null;
		try {
			// Only the registered filters need unslashing. Leave malformed shapes
			// intact for ReportRequest to reject without traversing nested arrays.
			$input = array_intersect_key( $_POST, array_flip( array( 'preset', 'start', 'end', 'statuses', 'source', 'channel', 'device', ...CampaignLabel::FIELDS ) ) );
			foreach ( $input as $key => $value ) {
				if ( is_string( $value ) ) {
					$input[ $key ] = wp_unslash( $value );
				} elseif ( 'statuses' === $key && is_array( $value ) ) {
					$input[ $key ] = array_map( static fn( $status ) => is_string( $status ) ? wp_unslash( $status ) : $status, $value );
				}
			}
			$filters = ReportRequest::parse( $input, wc_get_order_statuses(), new \DateTimeImmutable( 'now', wp_timezone() ) );
			$lock = ReportLock::acquire();
			$hosts   = array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ) );
			$service = new ReportService( $this->reader, new AttributionClassifier( $hosts ), diagnostics: $diagnostics, requestStarted: $request_started );
			$report  = $service->build( $filters );

			if ( $diagnostics ) {
				$report['diagnostics'] = $diagnostics->result( null );
			}
			wp_send_json_success( $report, 200, JSON_UNESCAPED_UNICODE );
		} catch ( ReportException $exception ) {
			$reason = $exception->reason();
			$error  = array( 'message' => $exception->getMessage(), 'reason' => $reason );
			if ( $diagnostics ) {
				$error['diagnostics'] = $diagnostics->result( $reason );
			}
			$status = match ( $exception->getCode() ) {
				ReportException::READ_FAILURE => 500,
				ReportException::REPORT_BUSY => 409,
				ReportException::REPORT_LOCK_UNAVAILABLE => 503,
				default => 422,
			};
			wp_send_json_error( $error, $status );
		} catch ( \Throwable $exception ) {
			// Keep metadata, database errors and exception traces out of the response.
			$error = array( 'message' => __('The report could not be generated. Shorten the date range or contact an administrator.', 'huk-order-analytics') );
			if ( $diagnostics ) {
				$error['diagnostics'] = $diagnostics->result( 'INTERNAL_ERROR' );
			}
			wp_send_json_error( $error, 500 );
		} finally {
			// WordPress AJAX terminates after sending JSON. PHP closes the handle at request teardown.
			$lock?->release();
		}
	}
}
