<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

// This class can also be loaded outside the plugin bootstrap.
require_once __DIR__ . '/OrderReader.php';

final class WooOrderReader implements OrderReader
{
    private ?array $currencies = null;
    public function ids(array $filters, int $limit): array
    {
        $ids = $this->checkedRead(fn() => $this->query(['type' => 'shop_order', 'status' => $filters['statuses'],
            'date_created' => $filters['start'] . '...' . $filters['end'], 'limit' => $limit,
            'return' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'paginate' => false, 'lang' => '']));
        foreach ($ids as &$id) {
            // WC may return decimal strings. Reject lossy casts and overflow.
            if (is_string($id) && (string) (int) $id === $id) {
                $id = (int) $id;
            }
            if (!is_int($id) || $id < 1) {
                throw ReportException::readFailure();
            }
        }
        unset($id);
        return $ids;
    }
    public function records(array $ids): array
    {
        try { return $this->checkedRead(fn() => $this->readRecords($ids)); }
        finally { RuntimeCache::releaseOrderReads(); }
    }
    private function readRecords(array $ids): array
    {
        // WooCommerce uses this hint for cache priming. The report needs attribution
        // metadata and refund totals, so avoid preloading items and refund objects.
        $orders = $this->query(['fields' => ['meta_data'], 'type' => 'shop_order', 'post__in' => $ids, 'limit' => count($ids),
            'status' => array_keys(wc_get_order_statuses()), 'return' => 'objects', 'paginate' => false,
            'orderby' => 'ID', 'order' => 'ASC', 'lang' => '']);
        $records = [];
        foreach ($orders as $order) {
            if (!$order instanceof \WC_Order || $order instanceof \WC_Order_Refund || !$order->get_date_created()) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
                throw new ReportException(__('The order could not be read.', 'huk-order-analytics'));
            }
            $meta = [];
            foreach (AttributionClassifier::KEYS as $key) {
                $meta[$key] = $this->metaValues($order, $key);
            }
            $created = $order->get_date_created()->getTimestamp();
            $iso = wp_date('Y-m-d\TH:i:sP', $created, wp_timezone());
            $records[] = ['id' => $order->get_id(), 'created' => $created,
                'date' => str_replace('T', ' ', substr($iso, 0, 19)), 'date_iso' => $iso,
                'device' => DeviceType::normalize($this->metaValues($order, 'device_type')),
                'campaign' => CampaignLabel::normalize($this->metaValues($order, 'utm_campaign')),
                'content' => CampaignLabel::normalize($this->metaValues($order, 'utm_content')),
                'utm_term' => CampaignLabel::normalize($this->metaValues($order, 'utm_term')),
                'utm_id' => CampaignLabel::normalize($this->metaValues($order, 'utm_id'), allowLongNumericId: true),
                'status' => $order->get_status('edit'), 'currency' => $order->get_currency('edit'),
                'total' => $order->get_total('edit'), 'refunded' => $order->get_total_refunded(), 'meta' => $meta,
                // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce maps this per-order meta capability; never substitute a broad role check.
                'edit_url' => current_user_can('edit_shop_order', $order->get_id()) ? $order->get_edit_order_url() : ''];
        }
        return $records;
    }
    private function metaValues(\WC_Order $order, string $key): array
    {
        $values = $order->get_meta('_wc_order_attribution_' . $key, false, 'edit');
        if (!is_array($values)) { throw ReportException::readFailure(); }
        return array_map(static fn($value) => $value instanceof \WC_Meta_Data ? $value->get_data()['value'] : $value,
            $values);
    }

    /** Observe only new DB diagnostics during the CRUD operation, including lazy refund reads. */
    private function checkedRead(callable $read): array
    {
        global $wpdb;
        $errors = count($GLOBALS['EZSQL_ERROR'] ?? []);
        $previous = $wpdb->last_error ?? '';
        $result = $read();
        $current = $wpdb->last_error ?? '';
        if (count($GLOBALS['EZSQL_ERROR'] ?? []) > $errors || ($current !== '' && $current !== $previous)) {
            throw ReportException::readFailure();
        }
        return $result;
    }

    private function query(array $args): array
    {
        // CPT drops empty query vars before WP_Query; restore Polylang's all-language flag.
        $allLanguages = static function (array $query): array {
            if (!empty($query['errors'])) { throw ReportException::readFailure(); }
            $query['lang'] = '';
            return $query;
        };
        add_filter('woocommerce_order_data_store_cpt_get_orders_query', $allLanguages, PHP_INT_MAX);
        try {
            $result = wc_get_orders($args);
            if (!is_array($result)) { throw ReportException::readFailure(); }
            return $result;
        }
        finally { remove_filter('woocommerce_order_data_store_cpt_get_orders_query', $allLanguages, PHP_INT_MAX); }
    }
    public function validCurrency(string $currency): bool
    {
        $this->currencies ??= get_woocommerce_currencies();
        return isset($this->currencies[$currency]);
    }
    public function precision(): int { return min(6, max(0, wc_get_price_decimals())); }
    public function generated(): string { return wp_date('Y-m-d H:i:s T', null, wp_timezone()); }
}
