# HUK Order Analytics for WooCommerce

Read-only order analytics using WooCommerce's existing orders and native attribution data.

**Current source version: 1.0.1.** This maintenance update addresses WordPress.org review feedback. The directory slug `huk-order-analytics` has been assigned; directory approval remains pending.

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

Use 64-bit PHP 8.3+, WordPress 7.0+ and WooCommerce 9.0+. Reporting requires the `manage_woocommerce` capability. Reliable writable local-file locking is required; unsupported locking fails closed. Shared/network filesystems and multi-node deployments are not qualified.

The repository root is the plugin source: `huk-order-analytics.php`, `src/`, `assets/`, `languages/`, `readme.txt` and `LICENSE`. Install an approved package through WordPress, activate it with WooCommerce active, and open **WooCommerce > Order Analytics**. Incompatible new activations are refused. If a dependency is downgraded after activation, reporting is blocked until compatibility is restored. The default lock directory is `huk-order-analytics` under the WordPress uploads base directory. The existing `HUK_ORDER_ANALYTICS_LOCK_DIRECTORY` override remains supported. Allow any running report to finish before upgrading from 1.0.0 or changing the lock directory.

Representative predecessor testing covered HPOS/CPT, Classic/Blocks, English/Ukrainian, PHP 8.3/8.4/8.5, MySQL 8.4 and MariaDB 11.4. That evidence is not a new qualification of every version/platform combination. PHP 8.6, MariaDB 10.11, Multisite, shared hosting and multi-node configurations remain unqualified. Minimum requirements are not a blanket promise of future-version compatibility.

The Beta 1 ZIP passed Plugin Check 2.2.0 and a focused English/Ukrainian smoke test on WordPress 7.2, WooCommerce 11.3.1, PHP 8.5.13 and MySQL 8.4.7 with legacy CPT storage. Reports, Order trends and all four CSV exports were checked in Chromium. This focused check does not replace full qualification across the target environments.

Beta 2 targeted checks passed on WooCommerce 9.0.0 and 10.8.1 with WordPress 7.0, PHP 8.3 and MySQL 8.4, covering HPOS/CPT and English/Ukrainian. These checks covered reports, native UTM values and string IDs, Order trends, financial totals and all four CSV exports, including coexistence with Feriya Order Analytics 1.2.2. The packaged Beta 2 also passed focused installation/browser checks on WooCommerce 9.0.0, 10.8.1 and 11.3.1. Activation refusal below WooCommerce 9.0 and runtime blocking after downgrade were verified using 8.9.3. This is targeted evidence, not a blanket compatibility claim.

The checked 1.0.0 installation ZIP passed Plugin Check 2.2.0, the official Readme Validator, PHP syntax checks and focused EN/UK browser smoke testing on WordPress 7.2, WooCommerce 11.3.1, PHP 8.5.13 and MySQL 8.4.7 with legacy CPT storage. Reports, Order trends and all four CSVs were checked; financial controls and CSV hashes remained unchanged. Earlier broader compatibility evidence remains historical. No full cross-platform qualification is claimed.

The checked 1.0.1 ZIP passed PHP syntax, nonce/authorization, concurrent report locking and crash recovery checks, PHP/JS language-pack precedence checks, Plugin Check and Readme Validator (0 errors, 0 warnings each). Focused English/Ukrainian smoke testing on WordPress 7.2, WooCommerce 11.3.1 and PHP 8.5.13 confirmed reports, Order trends, financial totals and all four CSV exports.

Install the verified `huk-order-analytics-1.0.1.zip` through **Plugins > Add New > Upload Plugin** once its GitHub Release is published. Package size: **104,623 bytes**. SHA-256: `c9a4cae9c8ea778473db1263cecb8a20f91538d9e9a736cf79d6aa07408816ae`.

## Privacy and limitations

The plugin reads existing data; it does not collect attribution, change WooCommerce orders, add visitor tracking or send analytics to external services. There is no AI API or external analytics account dependency. Missing historical attribution cannot be recovered by this plugin.

Reports and CSV can contain business-sensitive order IDs and merchant-defined UTM labels. Valid labels can contain personal data; validation is not anonymization. Protect downloaded exports. Interface preferences use browser localStorage; a local advisory lock file can remain after reports. See [readme.txt](readme.txt) for the full privacy and operational disclosures.

## Security and license

See [SECURITY.md](SECURITY.md) for reporting status and security boundaries. No active private vulnerability-reporting channel is claimed until configured and verified.

GPL-2.0-or-later; see [LICENSE](LICENSE). Product brand: HUK Order Analytics. Author: [HUK](https://www.huk.com.ua/). Changes are recorded in [CHANGELOG.md](CHANGELOG.md).
