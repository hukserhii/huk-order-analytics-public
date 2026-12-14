<?php
declare(strict_types=1);

namespace HUK\OrderAnalytics;

/** Read-only inputs to a report, scoped to the current store. */
interface OrderReader {
	/** Return candidate order IDs in ascending order, up to the supplied limit. */
	public function ids( array $filters, int $limit ): array;

	/** Read the order projections for a single candidate batch. */
	public function records( array $ids ): array;

	/** Accept currencies registered for this store. */
	public function validCurrency( string $currency ): bool;

	/** Decimal places used for display across this report. */
	public function precision(): int;

	/** Format the report generation time in the store timezone. */
	public function generated(): string;
}
