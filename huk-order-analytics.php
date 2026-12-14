<?php
/**
 * Plugin Name: HUK Order Analytics for WooCommerce
 * Description: Order analytics and marketing attribution for WooCommerce.
 * Version: 0.9.0-beta.1
 * Author: HUK
 * Author URI: https://www.huk.com.ua/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Requires Plugins: woocommerce
 * WC requires at least: 11.0
 * Text Domain: huk-order-analytics
 * Domain Path: /languages
 */
if (!defined('ABSPATH')) {
    exit;
}
define('HUK_ORDER_ANALYTICS_VERSION', '0.9.0-beta.1');
if (PHP_VERSION_ID < 80300 || PHP_INT_SIZE < 8 || version_compare((string) ($GLOBALS['wp_version'] ?? '0'), '7.0', '<')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>' . esc_html__('HUK Order Analytics requires 64-bit PHP 8.3 or later and WordPress 7.0 or later.', 'huk-order-analytics') . '</p></div>';
    });
    return;
}
spl_autoload_register(static function (string $class): void {
    $prefix = 'HUK\\OrderAnalytics\\';
    if (str_starts_with($class, $prefix)) {
        $name = substr($class, strlen($prefix));
        if (preg_match('/^[A-Za-z]+$/D', $name) && is_file(__DIR__ . '/src/' . $name . '.php')) {
            require_once __DIR__ . '/src/' . $name . '.php';
        }
    }
});
add_action('init', static function (): void {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Retain bundled translations for private/offline installs; WordPress.org language packs keep precedence.
    load_plugin_textdomain('huk-order-analytics', false, dirname(plugin_basename(__FILE__)) . '/languages');
}, 0);
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_action('plugins_loaded', static function (): void {
    if (!class_exists('WooCommerce') || !function_exists('wc_get_orders') || !defined('WC_VERSION') || version_compare((string) WC_VERSION, '11.0', '<')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>' . esc_html__('HUK Order Analytics requires WooCommerce 11.0 or later.', 'huk-order-analytics') . '</p></div>';
        });
        return;
    }
    (new \HUK\OrderAnalytics\AdminPage(__FILE__))->register();
    (new \HUK\OrderAnalytics\ReportController())->register();
});
