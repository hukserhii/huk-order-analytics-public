<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class AdminPage
{
    private string $hook = '';
    public function __construct(private string $file) {}
    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'assets']);
    }
    public function menu(): void
    {
        $this->hook = (string) add_submenu_page('woocommerce', __('Order Analytics', 'huk-order-analytics'), __('Order Analytics', 'huk-order-analytics'),
            // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers manage_woocommerce for its privileged store roles.
            'manage_woocommerce', 'huk-order-analytics', [$this, 'render']);
        if ($this->hook !== '') {
            add_action('admin_head-' . $this->hook, [$this, 'favicon']);
        }
    }

    public function favicon(): void
    {
        printf('<link rel="icon" type="image/png" sizes="32x32" href="%s">', esc_url(plugins_url('assets/images/huk-favicon.png', $this->file)));
    }

    public function assets(string $hook): void
    {
        if ($hook !== $this->hook || $this->hook === '') { return; }
        $assets = dirname($this->file) . '/assets/';
        wp_enqueue_style('huk-order-analytics', plugins_url('assets/admin.css', $this->file), [], HUK_ORDER_ANALYTICS_VERSION . '-' . substr(hash_file('sha256', $assets . 'admin.css'), 0, 12));
        $dependencies = ['wp-i18n'];
        wp_register_script('huk-order-analytics-trend', plugins_url('assets/trend.js', $this->file), [], substr(hash_file('sha256', $assets . 'trend.js'), 0, 12), true);
        $dependencies[] = 'huk-order-analytics-trend';
        wp_enqueue_script('huk-order-analytics', plugins_url('assets/admin.js', $this->file), $dependencies, HUK_ORDER_ANALYTICS_VERSION . '-' . substr(hash_file('sha256', $assets . 'admin.js'), 0, 12), true);
        $locale = determine_locale();
        $languagePack = WP_LANG_DIR . '/plugins/huk-order-analytics-' . $locale . '-' . md5('assets/admin.js') . '.json';
        wp_set_script_translations('huk-order-analytics', 'huk-order-analytics',
            is_readable($languagePack) ? WP_LANG_DIR . '/plugins' : dirname($this->file) . '/languages');
        wp_localize_script('huk-order-analytics', 'hukOrderAnalytics', [
            'url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce(ReportController::ACTION),
            'locale' => $locale, 'weekStart' => (int) get_option('start_of_week'),
            'sources' => AttributionClassifier::sourceLabels(), 'devices' => DeviceType::labels(), 'channels' => AttributionClassifier::channelLabels(),
            'csvLabels' => ['sources' => AttributionClassifier::SOURCES, 'devices' => DeviceType::LABELS, 'channels' => AttributionClassifier::CHANNELS],
            'statuses' => ReportRequest::statuses(wc_get_order_statuses()), 'periods' => ReportRequest::periods(new \DateTimeImmutable('now', wp_timezone())),
            'uiScope' => wp_hash('huk-order-analytics-ui:' . get_current_blog_id() . ':' . get_current_user_id()),
        ]);
    }
    private function sourceOptions(): void
    {
        $groups = [
            [__('Social networks', 'huk-order-analytics'), ['instagram', 'facebook', 'pinterest', 'linkedin', 'x', 'threads', 'other_social']],
            [__('Search engines', 'huk-order-analytics'), ['google', 'bing', 'yahoo', 'duckduckgo', 'brave_search', 'ecosia', 'other_search']],
            [__('AI platforms', 'huk-order-analytics'), AttributionClassifier::AI_SOURCES],
            [__('Messaging platforms', 'huk-order-analytics'), ['telegram', 'whatsapp', 'viber']],
            [__('Video platforms', 'huk-order-analytics'), ['tiktok', 'youtube']],
        ];
        $groups[] = [__('Other sources', 'huk-order-analytics'), array_diff(array_keys(AttributionClassifier::SOURCES), ...array_column($groups, 1))];
        $labels = AttributionClassifier::sourceLabels();
        foreach ($groups as [$name, $sources]) {
            printf('<optgroup label="%s">', esc_attr($name));
            foreach ($sources as $source) {
                printf('<option value="%s">%s</option>', esc_attr($source), esc_html($labels[$source]));
            }
            echo '</optgroup>';
        }
    }

    private function utmTable(string $field, string $title): void
    {
        $id = 'hukoa-' . $field;
        $columns = $field === 'content' ? [__('UTM content', 'huk-order-analytics'), __('Campaign', 'huk-order-analytics')] : [__('Campaign', 'huk-order-analytics')];
        $columns = array_merge($columns, [__('Source', 'huk-order-analytics'), __('Channel', 'huk-order-analytics'), __('Count', 'huk-order-analytics'), __('Share', 'huk-order-analytics'), __('Total after refunds', 'huk-order-analytics'), __('Average order value', 'huk-order-analytics'), __('Details', 'huk-order-analytics')]);
        ?>
        <section class="hukoa-panel hukoa-utm" id="<?php echo esc_attr($id . '-section'); ?>" aria-labelledby="<?php echo esc_attr($id . '-title'); ?>" hidden>
            <div class="hukoa-section-header">
                <?php $this->blockHeading($id, $title); ?>
                <div class="hukoa-section-actions" id="<?php echo esc_attr($id . '-actions'); ?>">
                    <label><?php esc_html_e('Sort by', 'huk-order-analytics'); ?> <select id="<?php echo esc_attr($id . '-sort'); ?>">
                        <option value="count"><?php esc_html_e('Count ↓', 'huk-order-analytics'); ?></option>
                        <option value="amount"><?php esc_html_e('Currency ↑, amount ↓', 'huk-order-analytics'); ?></option>
                        <option value="name"><?php esc_html_e('Name ↑', 'huk-order-analytics'); ?></option>
                    </select></label>
                    <button id="<?php echo esc_attr($id . '-csv'); ?>" class="button" type="button" disabled><?php esc_html_e('Summary CSV', 'huk-order-analytics'); ?></button>
                </div>
            </div>
            <div id="<?php echo esc_attr($id . '-body'); ?>">
            <p id="<?php echo esc_attr($id . '-empty'); ?>" class="hukoa-muted" hidden></p>
            <div class="hukoa-table-scroll" role="region" tabindex="0" aria-labelledby="<?php echo esc_attr($id . '-title'); ?>">
                <table class="widefat striped hukoa-utm-table">
                    <thead><tr><?php foreach ($columns as $column) : ?><th scope="col"><?php echo esc_html($column); ?></th><?php endforeach; ?></tr></thead>
                    <tbody id="<?php echo esc_attr($id . '-rows'); ?>"></tbody>
                </table>
            </div>
            <nav id="<?php echo esc_attr($id . '-nav'); ?>" class="hukoa-pagination" aria-labelledby="<?php echo esc_attr($id . '-title'); ?>" hidden>
                <span id="<?php echo esc_attr($id . '-page'); ?>" class="hukoa-muted" aria-live="polite"></span>
                <div><button id="<?php echo esc_attr($id . '-prev'); ?>" type="button" class="button"><?php esc_html_e('Previous', 'huk-order-analytics'); ?></button>
                    <button id="<?php echo esc_attr($id . '-next'); ?>" type="button" class="button"><?php esc_html_e('Next', 'huk-order-analytics'); ?></button></div>
            </nav>
            </div>
        </section>
        <?php
    }

    private function blockHeading(string $id, string $title): void
    {
        ?>
        <h2 id="<?php echo esc_attr($id . '-title'); ?>">
            <button class="hukoa-block-toggle" id="<?php echo esc_attr($id . '-toggle'); ?>" type="button" aria-expanded="true" aria-controls="<?php echo esc_attr($id . '-body'); ?>"><?php echo esc_html($title); ?></button>
        </h2>
        <?php
    }

    public function render(): void
    {
        // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers manage_woocommerce; preserve the approved capability contract.
        if (!current_user_can('manage_woocommerce')) { wp_die(esc_html__('You do not have permission to access this report.', 'huk-order-analytics')); }
        ?>
        <div class="wrap">
        <hr class="wp-header-end">
        <div class="hukoa-root">
            <header class="hukoa-page-header">
                <div class="hukoa-brand">
                    <img src="<?php echo esc_url(plugins_url('assets/images/huk-logo.svg', $this->file)); ?>" alt="HUK" width="1259" height="354">
                </div>
                <div>
                    <h1><?php esc_html_e('Order Analytics', 'huk-order-analytics'); ?></h1>
                    <p class="hukoa-muted"><?php /* translators: %s: store time zone. */ printf(esc_html__('Orders by traffic source. Time zone: %s. All store languages.', 'huk-order-analytics'), '<strong>' . esc_html(wp_timezone_string()) . '</strong>'); ?></p>
                </div>
            </header>
            <form id="hukoa-filters" class="hukoa-panel" aria-labelledby="hukoa-filters-title">
                <h2 id="hukoa-filters-title"><?php esc_html_e('Report filters', 'huk-order-analytics'); ?></h2>
                <div id="hukoa-filter-body">
                <div class="hukoa-filter-grid">
                <label><?php esc_html_e('Date range', 'huk-order-analytics'); ?> <select name="preset" id="hukoa-preset">
                    <?php foreach (['today' => __('Today', 'huk-order-analytics'), 'yesterday' => __('Yesterday', 'huk-order-analytics'), '7' => __('Last 7 days', 'huk-order-analytics'), '30' => __('Last 30 days', 'huk-order-analytics'), '90' => __('Last 90 days', 'huk-order-analytics'), 'month' => __('This month', 'huk-order-analytics'), 'previous_month' => __('Last month', 'huk-order-analytics'), 'year' => __('This year', 'huk-order-analytics'), 'custom' => __('Custom date range', 'huk-order-analytics')] as $value => $label) : ?>
                        <option value="<?php echo esc_attr((string) $value); ?>" <?php selected((string) $value, '30'); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e('From', 'huk-order-analytics'); ?> <input name="start" id="hukoa-start" type="date" required></label>
                <label><?php esc_html_e('To', 'huk-order-analytics'); ?> <input name="end" id="hukoa-end" type="date" required></label>
                <div class="hukoa-status-field">
                <label for="hukoa-statuses" id="hukoa-status-label"><?php esc_html_e('Order statuses', 'huk-order-analytics'); ?></label>
                <select id="hukoa-statuses" name="statuses[]" multiple size="5" required>
                    <?php foreach (ReportRequest::statuses(wc_get_order_statuses()) as $status => $label) : ?>
                        <option value="<?php echo esc_attr($status); ?>" selected><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="hukoa-status-picker" hidden>
                    <button class="button hukoa-status-trigger" id="hukoa-status-trigger" type="button" aria-expanded="false" aria-controls="hukoa-status-panel" aria-describedby="hukoa-status-help"><?php esc_html_e('All statuses', 'huk-order-analytics'); ?></button>
                    <div id="hukoa-status-panel" class="hukoa-status-panel" role="group" aria-labelledby="hukoa-status-label" hidden>
                        <div class="hukoa-status-actions">
                            <button class="button" id="hukoa-statuses-all" type="button"><?php esc_html_e('Select all', 'huk-order-analytics'); ?></button>
                            <button class="button" id="hukoa-statuses-none" type="button"><?php esc_html_e('Clear all', 'huk-order-analytics'); ?></button>
                        </div>
                        <div class="hukoa-status-options">
                        <?php foreach (ReportRequest::statuses(wc_get_order_statuses()) as $status => $label) : ?>
                            <label><input type="checkbox" data-hukoa-status="<?php echo esc_attr($status); ?>" checked> <span><?php echo esc_html($label); ?></span></label>
                        <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <span id="hukoa-status-help" class="hukoa-muted hukoa-field-help"><?php esc_html_e('You can select multiple statuses.', 'huk-order-analytics'); ?></span>
                </div>
                <label><?php esc_html_e('Source', 'huk-order-analytics'); ?> <select name="source"><option value=""><?php esc_html_e('All sources', 'huk-order-analytics'); ?></option>
                    <?php $this->sourceOptions(); ?>
                </select></label>
                <label><?php esc_html_e('Channel', 'huk-order-analytics'); ?> <select name="channel"><option value=""><?php esc_html_e('All channels', 'huk-order-analytics'); ?></option>
                    <?php foreach (AttributionClassifier::channelLabels() as $channel => $label) : ?>
                        <option value="<?php echo esc_attr($channel); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e('Device type', 'huk-order-analytics'); ?> <select name="device"><option value=""><?php esc_html_e('All devices', 'huk-order-analytics'); ?></option>
                    <?php foreach (DeviceType::labels() as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e('Report view', 'huk-order-analytics'); ?> <select id="hukoa-report-mode" aria-controls="hukoa-campaign-section hukoa-content-section">
                    <option value="main"><?php esc_html_e('Main report', 'huk-order-analytics'); ?></option>
                    <option value="campaign"><?php esc_html_e('Main report + UTM campaigns', 'huk-order-analytics'); ?></option>
                    <option value="content"><?php esc_html_e('Main report + UTM content', 'huk-order-analytics'); ?></option>
                    <option value="both"><?php esc_html_e('Full report with UTM', 'huk-order-analytics'); ?></option>
                </select></label>
                </div>
                <div class="hukoa-utm-controls">
                <details id="hukoa-utm-filters">
                    <summary><span class="hukoa-utm-summary-label"><?php esc_html_e('Additional UTM filters', 'huk-order-analytics'); ?></span> <span id="hukoa-utm-filter-count" class="hukoa-utm-badge" hidden></span></summary>
                    <div class="hukoa-filter-grid hukoa-utm-filter-grid">
                <?php foreach (['campaign' => [__('UTM campaign', 'huk-order-analytics'), __('All campaigns', 'huk-order-analytics'), __('Find a campaign', 'huk-order-analytics')], 'content' => [__('UTM content', 'huk-order-analytics'), __('All content', 'huk-order-analytics'), __('Find content', 'huk-order-analytics')]] as $field => [$title, $all, $search]) : ?>
                    <div class="hukoa-utm-field">
                        <label><?php echo esc_html($title); ?> <select name="<?php echo esc_attr($field); ?>" id="<?php echo esc_attr('hukoa-filter-' . $field); ?>" aria-describedby="hukoa-utm-first-report">
                            <option value=""><?php echo esc_html($all); ?></option>
                        </select></label>
                        <label hidden><span class="screen-reader-text"><?php echo esc_html($search); ?></span>
                            <input type="search" id="<?php echo esc_attr('hukoa-search-' . $field); ?>" placeholder="<?php echo esc_attr($search); ?>" aria-controls="<?php echo esc_attr('hukoa-filter-' . $field); ?>"></label>
                    </div>
                <?php endforeach; ?>
                    </div>
                    <p class="hukoa-muted" id="hukoa-utm-help" hidden><?php esc_html_e('Select labels and generate the report again to narrow the results. To view campaign content, select “Main report + UTM content” or “Full report with UTM”.', 'huk-order-analytics'); ?></p>
                </details>
                <button class="button" id="hukoa-utm-reset" type="button" hidden><?php esc_html_e('Clear UTM filters', 'huk-order-analytics'); ?></button>
                <p id="hukoa-utm-first-report" class="hukoa-muted"><?php esc_html_e('Available UTM labels appear after you generate a report. All campaigns and content are included by default.', 'huk-order-analytics'); ?></p>
                <p id="hukoa-utm-filter-state" class="hukoa-muted" role="status" hidden></p>
                </div>
                <div class="hukoa-filter-footer">
                    <p class="hukoa-muted"><?php esc_html_e('The initial query can match up to 10,000 orders. For large reports, shorten the date range or select fewer statuses.', 'huk-order-analytics'); ?></p>
                    <?php if (ReportDiagnostics::isAvailable()) : ?>
                    <label class="hukoa-diagnostics-toggle"><input type="checkbox" id="hukoa-diagnostics-opt-in" name="huk_order_analytics_diagnostics" value="1"> <?php esc_html_e('Diagnostics for this request', 'huk-order-analytics'); ?></label>
                    <?php endif; ?>
                    <button class="button button-primary" type="submit"><?php esc_html_e('Generate report', 'huk-order-analytics'); ?></button>
                </div>
                </div>
            </form>
            <div id="hukoa-loader" class="hukoa-panel hukoa-loader" hidden>
                <span class="hukoa-spinner" aria-hidden="true"></span>
                <span id="hukoa-elapsed" class="hukoa-elapsed" aria-hidden="true"></span>
                <span id="hukoa-loading-message" role="status" aria-atomic="true"></span>
            </div>
            <div id="hukoa-message" class="notice notice-info inline" role="status" aria-live="polite" hidden><p id="hukoa-message-text"></p></div>
            <section id="hukoa-report" hidden aria-label="<?php esc_attr_e('Report by source', 'huk-order-analytics'); ?>">
                <div id="hukoa-report-pending" class="notice notice-warning inline" role="status" hidden><p><?php esc_html_e('The previous report is displayed. Select “Generate report” to apply the changes and restore export.', 'huk-order-analytics'); ?></p></div>
                <p id="hukoa-generated" class="hukoa-muted"></p>
                <div id="hukoa-summary">
                    <section aria-labelledby="hukoa-counts-title">
                        <h2 id="hukoa-counts-title"><?php esc_html_e('Orders', 'huk-order-analytics'); ?></h2><div id="hukoa-counts" class="hukoa-metric-grid"></div>
                        <details class="hukoa-help"><summary><?php esc_html_e('What does attribution coverage mean?', 'huk-order-analytics'); ?></summary><p><?php esc_html_e('This is the share of orders with at least one stored attribution signal. The source may still be unknown.', 'huk-order-analytics'); ?></p></details>
                    </section>
                    <section aria-labelledby="hukoa-financial-title">
                        <h2 id="hukoa-financial-title"><?php esc_html_e('Order totals', 'huk-order-analytics'); ?></h2>
                        <p class="hukoa-muted"><?php esc_html_e('Includes shipping and taxes, minus recorded refunds. Each currency is shown separately.', 'huk-order-analytics'); ?></p>
                        <div class="notice notice-info inline"><p><?php esc_html_e('Order totals do not represent payments received or profit. An order status does not confirm payment.', 'huk-order-analytics'); ?></p></div>
                        <div id="hukoa-financial" class="hukoa-financial-grid"></div>
                    </section>
                </div>
                <div class="hukoa-distribution">
                <section class="hukoa-panel hukoa-source-chart-panel" aria-labelledby="hukoa-chart-title">
                <h2 id="hukoa-chart-title"><?php esc_html_e('Breakdown by source', 'huk-order-analytics'); ?></h2><div id="hukoa-chart"></div>
                </section>
                <section class="hukoa-panel" aria-labelledby="hukoa-devices-title">
                    <h2 id="hukoa-devices-title"><?php esc_html_e('Orders by device', 'huk-order-analytics'); ?></h2>
                    <table class="widefat striped hukoa-device-table">
                        <thead><tr><th scope="col"><?php esc_html_e('Device', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Count', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Share', 'huk-order-analytics'); ?></th></tr></thead>
                        <tbody id="hukoa-devices"></tbody>
                    </table>
                </section>
                </div>
                <section id="hukoa-trend" class="hukoa-panel hukoa-trend" aria-labelledby="hukoa-trend-title" hidden>
                    <div class="hukoa-section-header"><?php $this->blockHeading('hukoa-trend', __('Order trends', 'huk-order-analytics')); ?></div>
                    <div id="hukoa-trend-body"></div>
                </section>
                <section class="hukoa-panel" aria-labelledby="hukoa-sources-title">
                <div class="hukoa-section-header"><?php $this->blockHeading('hukoa-sources', __('Order sources', 'huk-order-analytics')); ?>
                <div class="hukoa-section-actions" id="hukoa-sources-actions">
                <label><?php esc_html_e('Sort by', 'huk-order-analytics'); ?> <select id="hukoa-group-sort"><option value="count"><?php esc_html_e('Count ↓', 'huk-order-analytics'); ?></option><option value="source"><?php esc_html_e('Name ↑', 'huk-order-analytics'); ?></option></select></label>
                <button id="hukoa-export-summary" class="button" type="button" disabled><?php esc_html_e('Summary CSV', 'huk-order-analytics'); ?></button>
                </div>
                </div>
                <div id="hukoa-sources-body">
                <div class="hukoa-table-scroll" role="region" tabindex="0" aria-label="<?php esc_attr_e('Source statistics, horizontally scrollable', 'huk-order-analytics'); ?>">
                <table class="widefat striped hukoa-sources-table"><caption class="screen-reader-text"><?php esc_html_e('Order statistics by source, with currencies shown separately', 'huk-order-analytics'); ?></caption><thead><tr><th scope="col"><?php esc_html_e('Source', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Count', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Share', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Order total after refunds', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Average order value', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Details', 'huk-order-analytics'); ?></th></tr></thead><tbody id="hukoa-groups"></tbody></table>
                </div></div></section>
                <?php $this->utmTable('campaign', __('UTM campaigns', 'huk-order-analytics')); ?>
                <?php $this->utmTable('content', __('UTM content', 'huk-order-analytics')); ?>
                <section class="hukoa-panel" aria-labelledby="hukoa-details-title">
                <div class="hukoa-section-header"><?php $this->blockHeading('hukoa-details', __('Order details', 'huk-order-analytics')); ?>
                <div class="hukoa-section-actions" id="hukoa-details-actions">
                <label><?php esc_html_e('Sort by', 'huk-order-analytics'); ?> <select id="hukoa-detail-sort"><option value="date"><?php esc_html_e('Date ↓', 'huk-order-analytics'); ?></option><option value="id"><?php esc_html_e('Order ID ↑', 'huk-order-analytics'); ?></option><option value="amount"><?php esc_html_e('Currency ↑, amount ↓', 'huk-order-analytics'); ?></option></select></label>
                <button id="hukoa-export-details" class="button" type="button" disabled><?php esc_html_e('Detailed CSV', 'huk-order-analytics'); ?></button>
                </div></div>
                <div id="hukoa-details-body">
                <div class="hukoa-detail-filters">
                <label><?php esc_html_e('Source in order details', 'huk-order-analytics'); ?> <select id="hukoa-detail-source"><option value=""><?php esc_html_e('All report sources', 'huk-order-analytics'); ?></option>
                    <?php $this->sourceOptions(); ?>
                </select></label>
                <div id="hukoa-detail-utm-selection" hidden>
                    <span id="hukoa-detail-utm-label"></span>
                    <span id="hukoa-detail-utm-count" class="hukoa-muted" role="status"></span>
                    <button id="hukoa-detail-utm-clear" type="button" class="button"><?php esc_html_e('Clear UTM drill-down', 'huk-order-analytics'); ?></button></div>
                </div>
                <div class="hukoa-table-scroll" role="region" tabindex="0" aria-label="<?php esc_attr_e('Orders, horizontally scrollable', 'huk-order-analytics'); ?>">
                <table class="widefat striped hukoa-details-table" id="hukoa-details-table"><caption class="screen-reader-text"><?php esc_html_e('Orders in the selected report', 'huk-order-analytics'); ?></caption><thead><tr><th scope="col"><?php esc_html_e('Orders', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Date', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Status', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Source', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Channel', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Device', 'huk-order-analytics'); ?></th><th scope="col"><?php esc_html_e('Total after refunds', 'huk-order-analytics'); ?></th><th scope="col" data-hukoa-utm-column hidden><?php esc_html_e('UTM campaign', 'huk-order-analytics'); ?></th><th scope="col" data-hukoa-utm-column hidden><?php esc_html_e('UTM content', 'huk-order-analytics'); ?></th><th scope="col" data-hukoa-utm-column hidden><?php esc_html_e('UTM source', 'huk-order-analytics'); ?></th><th scope="col" data-hukoa-utm-column hidden><?php esc_html_e('UTM medium', 'huk-order-analytics'); ?></th><th scope="col" data-hukoa-utm-column hidden><?php esc_html_e('UTM term', 'huk-order-analytics'); ?></th><th scope="col" data-hukoa-utm-column hidden><?php esc_html_e('UTM ID', 'huk-order-analytics'); ?></th></tr></thead><tbody id="hukoa-details"></tbody></table>
                </div>
                <nav class="hukoa-pagination" aria-label="<?php esc_attr_e('Order pages', 'huk-order-analytics'); ?>"><span id="hukoa-range" class="hukoa-muted" aria-live="polite"></span><div><button id="hukoa-prev" class="button" type="button" aria-label="<?php esc_attr_e('Previous order page', 'huk-order-analytics'); ?>"><?php esc_html_e('Previous', 'huk-order-analytics'); ?></button> <span id="hukoa-page"></span> <button id="hukoa-next" class="button" type="button" aria-label="<?php esc_attr_e('Next order page', 'huk-order-analytics'); ?>"><?php esc_html_e('Next', 'huk-order-analytics'); ?></button></div></nav>
                </div>
                </section>
            </section>
            <?php if (ReportDiagnostics::isAvailable()) : ?>
            <details id="hukoa-diagnostics" class="hukoa-panel hukoa-monitor" hidden>
                <summary><?php esc_html_e('Report diagnostics', 'huk-order-analytics'); ?></summary>
                <dl id="hukoa-diagnostics-data"></dl>
            </details>
            <?php endif; ?>
        </div>
        </div>
        <?php
    }
}
