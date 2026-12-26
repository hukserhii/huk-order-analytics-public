# HUK Order Analytics for WooCommerce

Read-only order analytics using WooCommerce's existing orders and native attribution data.

**Current source version 1.0.2** lowers the WordPress minimum to 6.8 and refreshes the Ukrainian translation.

**Developed by:** [HUK — WordPress & WooCommerce Development](https://www.huk.com.ua/en/)

**Source code:** [GitHub](https://github.com/hukserhii/huk-order-analytics-public)

## Features

- Order counts, attribution coverage, unknown sources and Top Source, including ties.
- Totals after recorded refunds and average order value, separated by currency without currency conversion.
- Date, status, source, channel, device and UTM filters; campaign/content summaries and drill-down to orders.
- All six native UTM fields, preserving long string IDs and leading zeros.
- Order trends by day, week and month, with exact values, store timezone and WordPress week start.
- Four CSV exports: Sources, Campaigns, UTM Content and Orders.
- English interface and Ukrainian localization, including CSV headings and system labels.
- Responsive administration interface and bounded, on-demand reporting with one active report per store.

## Requirements and installation

Use 64-bit PHP 8.3+, WordPress 6.8+ and a compatible WooCommerce version starting at 9.0. Reporting requires the `manage_woocommerce` capability. Reliable writable local-file locking is required; unsupported locking fails closed. Shared/network filesystems and multi-node deployments are not qualified.

The repository root is the plugin source: `huk-order-analytics.php`, `src/`, `assets/`, `languages/`, `readme.txt` and `LICENSE`. Install an approved package through WordPress, activate it with WooCommerce active, and open **WooCommerce > Order Analytics**. Incompatible new activations are refused. If a dependency is downgraded after activation, reporting is blocked until compatibility is restored. The default lock directory is `huk-order-analytics` under the WordPress uploads base directory. The existing `HUK_ORDER_ANALYTICS_LOCK_DIRECTORY` override remains supported. Allow any running report to finish before upgrading from 1.0.0 or changing the lock directory.

## Version 1.0.2 verification

The installation package passed focused tests on WordPress 6.8 with WooCommerce 10.4.3 and legacy order storage, and WordPress 7.2 with WooCommerce 11.3.1 and HPOS. Both configurations used PHP 8.3 and MariaDB 11.4. WordPress 6.7.12 refused activation. Chromium checks covered English and Ukrainian on desktop and emulated mobile screens, including refund totals, Order trends and all four CSV exports. These checks cover the listed configurations only.

When available, use the installation package `huk-order-analytics-1.0.2.zip` from [GitHub Releases](https://github.com/hukserhii/huk-order-analytics-public/releases). The verified ZIP contains 27 files and is 105,133 bytes. Its SHA-256 is `f102b4ed47311b9996910e8d1efa121cd931b26bb660299822ffa993645e12a0`.

## Privacy and limitations

The plugin reads existing data; it does not collect attribution, change WooCommerce orders, add visitor tracking or send analytics to external services. There is no AI API or external analytics account dependency. Missing historical attribution cannot be recovered by this plugin.

Reports and CSV can contain business-sensitive order IDs and merchant-defined UTM labels. Valid labels can contain personal data; validation is not anonymization. Protect downloaded exports. Interface preferences use browser localStorage; a local advisory lock file can remain after reports. See [readme.txt](readme.txt) for the full privacy and operational disclosures.

## Security and license

See [SECURITY.md](SECURITY.md) for reporting status and security boundaries. No active private vulnerability-reporting channel is claimed until configured and verified.

GPL-2.0-or-later; see [LICENSE](LICENSE). Product brand: HUK Order Analytics. Author: [HUK](https://www.huk.com.ua/). Changes are recorded in [CHANGELOG.md](CHANGELOG.md).
