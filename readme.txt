=== HUK Order Analytics for WooCommerce ===
Contributors: hukserhii
Tags: woocommerce, analytics, order attribution, utm, reports
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.3
Requires Plugins: woocommerce
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Read-only WooCommerce order analytics with native attribution, currency-separated totals, order trends and CSV exports.

== Description ==

HUK Order Analytics helps store administrators understand existing WooCommerce orders and their recorded marketing attribution. Reports are generated on request inside WooCommerce > Order Analytics.

The plugin reads WooCommerce data through its order APIs. It does not collect attribution, add tracking scripts or change orders. Reports depend on the data WooCommerce has already saved; missing attribution cannot be recovered retrospectively.

**Developed by:** [HUK — WordPress & WooCommerce Development](https://www.huk.com.ua/en/)

**Source code:** [GitHub](https://github.com/hukserhii/huk-order-analytics-public)

== Features ==

* Order counts, attribution coverage, unknown sources and Top Source, including ties.
* Totals after recorded refunds and average order value, reported separately for each currency without exchange-rate conversion.
* Source, channel and device breakdowns; date, order-status and attribution filters.
* Campaign and UTM content summaries with drill-down to order details.
* All six native UTM fields: source, medium, campaign, content, term and ID. IDs remain strings, preserving long values and leading zeros.
* Order trends by day, week or month using the store timezone and WordPress week start, with exact values and separate currencies.
* Four CSV exports: Sources, Campaigns, UTM Content and Orders.
* The interface, CSV headings and system labels are available in English, Ukrainian, German, Spanish, French, Italian, Polish and Brazilian Portuguese. Original UTM values are not translated.
* Responsive administration interface, accessible controls and report loading feedback.
* Bounded request-time reporting and one active report per store. Failures do not return partial financial reports.

There is no advertising-cost import, multi-touch collector, external analytics account, AI API dependency or background analytics service.

== Installation ==

1. Use a 64-bit PHP 8.3 or later environment with WordPress 6.8 or later and WooCommerce 9.0 or later installed and active.
2. Download the installation ZIP and install it through Plugins > Add New > Upload Plugin, or place its huk-order-analytics directory inside wp-content/plugins.
3. Activate HUK Order Analytics for WooCommerce through the WordPress Plugins screen.
4. Open WooCommerce > Order Analytics using an account with the manage_woocommerce capability.
5. Select the report period and filters, then select Generate report.

Activation validates compatibility before accepting a new activation. If an already-active installation becomes incompatible after a dependency downgrade, reporting is blocked and an administrative notice explains the requirement.

The default lock directory is the huk-order-analytics subdirectory of the WordPress uploads base directory, independent of year and month. It is created when needed. Hosts may configure HUK_ORDER_ANALYTICS_LOCK_DIRECTORY as a trusted existing absolute directory dedicated to this installation. The directory must support writable local files and reliable advisory flock locking. If safe locking is unavailable, report generation is refused. Multi-node hosting and arbitrary network filesystems are not qualified.

== Frequently Asked Questions ==

= Does this plugin track visitors or save attribution? =

No. It reads attribution already recorded on WooCommerce orders. WooCommerce and other store plugins may perform their own collection and require their own consent/privacy configuration.

= Does it support HPOS and legacy order storage? =

It uses WooCommerce CRUD and declares HPOS compatibility. HPOS and legacy CPT reports have been tested in the documented local configurations. This is not a guarantee for every theme, extension or hosting configuration.

= What versions have been tested? =

The compatibility audit also covered WordPress 6.8 with WooCommerce 10.4.3 and WordPress 6.8.13 and 6.9.12 with WooCommerce 9.0.0. Representative local testing includes WordPress 7.0, 7.1.5 and 7.2, WooCommerce 9.0.0, 10.8.1, 11.0 and 11.3.1, and PHP 8.3, 8.4 and 8.5 in the recorded test lanes. WordPress 7.2 was checked with PHP 8.5 and MySQL 8.4. The Beta 2 compatibility checks covered WooCommerce 9.0.0 and 10.8.1 on WordPress 7.0/PHP 8.3 with HPOS/CPT and EN/UK; a short reference check used WooCommerce 11.3.1 on WordPress 7.2/PHP 8.5. This is not an exhaustive cross-product of versions. PHP 8.6, Multisite, real shared hosting and multi-node deployments are not qualified. MySQL 8.4 and MariaDB 11.4 have local test evidence; no database-version activation gate is imposed.

= What do financial totals represent? =

Reports use each included order's total minus recorded refunds. Average order value uses the included order count for that currency. Status/date filters affect which orders are included. Currencies are never combined or converted. These order analytics are not accounting or payment-settlement reconciliation.

= Why is a source Unknown? =

Attribution may be absent, invalid or conflicting. Direct requires WooCommerce's explicit direct-visit classification. Valid custom sources are retained; missing data is not automatically treated as Direct.

= Why can a report be refused? =

Candidate count, memory, time, cardinality and response size are independently bounded. The current maximum is 10,000 candidates, and another active report can make the store busy. Shorten the report period or wait for the existing request to finish. Extended currently remains within Adaptive limits; a high PHP memory_limit does not imply unlimited hosting resources.

= Who can view diagnostics and export data? =

Reporting and CSV require manage_woocommerce. Detailed diagnostics additionally require manage_options, the debug configuration and an explicit diagnostics request. Diagnostics are not enabled for ordinary visitors.

== Privacy ==

HUK Order Analytics introduces no visitor cookies, telemetry, tracking pixels or external analytics/AI connections. Report generation uses authenticated same-origin WordPress AJAX; exports are prepared in the authorized user's browser.

The plugin processes order IDs, dates, statuses, amounts, currencies and existing attribution metadata. It does not deliberately project billing addresses, customer email addresses or IP addresses into reports. WooCommerce order objects may load additional data in server memory. Valid merchant-defined UTM labels can contain personal information; validation and escaping are not anonymization.

UI preferences are stored in browser localStorage under a site/user-scoped key. They contain interface state, not report rows, credentials or chosen UTM labels. Reports remain in the open page until replaced or the page is closed. Downloaded CSV files are retained by the user/browser and should be protected as store data.

There are no plugin-owned report tables or persistent analytics results. A small empty lock file can remain in the configured directory after requests; deleting it during an active report can defeat locking and is not recommended. Deactivation/deletion does not erase WooCommerce orders or attribution, downloaded exports, or browser preferences. Browser site-data controls can remove local preferences.

Store operators remain responsible for access permissions, lawful processing, upstream collection/consent, export retention and the privacy behavior of the rest of the store.

== Screenshots ==

1. Dashboard with order counts, attribution coverage and currency-separated totals after refunds.
2. Order trends with day, week and month grouping, currency selection and exact values.
3. Report filters for dates, order statuses, sources, channels, devices and UTM values.
4. Source and campaign breakdowns with drill-down and CSV export.
5. Order details with all six native UTM fields and long string IDs.
6. Responsive mobile dashboard with compact filters and multi-currency totals.
7. Mobile order cards with expandable UTM details.

== Changelog ==

= 1.0.3 =
* Add German, Spanish, French, Italian, Polish and Brazilian Portuguese translations for the dashboard and CSV exports.
* Keep installed WordPress language packs ahead of bundled translations.

= 1.0.2 =
* Lower the WordPress minimum to 6.8 for activation and reporting.
* Refresh Ukrainian translations and add developer and source code links.

= 1.0.1 =
* Sanitize report nonces before verification.
* Store empty advisory lock files in a dedicated uploads-base subdirectory while preserving safe concurrent report protection.
* Retain bundled English/Ukrainian localization for standalone installations.

= 1.0.0 =
* First stable release following beta testing.
* Retain read-only reporting, native attribution, currency-separated financial totals, Order trends and four localized CSV exports.
* Require WordPress 7.0+, WooCommerce 9.0+ and 64-bit PHP 8.3+.

= 0.9.0-beta.2 =
* Support WooCommerce 9.0 or later with unchanged WordPress/PHP requirements.
* Validate compatibility during activation and bootstrap; retain fail-closed reporting after downgrade.
* Synchronize localized compatibility messages without changing analytics, UI or CSV contracts.

= 0.9.0-beta.1 =
* Beta version preparation following owner acceptance of Phase 8.
* Existing functionality, requirements, UI and financial/CSV contracts are unchanged.

= 0.1.0-dev =
* Independent HUK development baseline with read-only WooCommerce order reporting.
* Native attribution and six-field UTM reporting, localized CSV exports and resource safeguards.
* Responsive EN/UK dashboard with Order trends and request diagnostics.
* WordPress.org compliance preparation; not a public stable release.
