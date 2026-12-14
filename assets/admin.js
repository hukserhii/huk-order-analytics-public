/* global hukOrderAnalytics */
(() => {
    'use strict';
    const config = hukOrderAnalytics;
    const get = (id) => document.getElementById(id);
    const controls = new Map();
    const syncControl = field => controls.get(field)?.();
    const form = get('hukoa-filters');
    if (!form) return;
    let report = null;
    let page = 1;
    let detailUtm = null;
    const utmFields = ['campaign', 'content'];
    const utmPages = {campaign: 1, content: 1};
    const blocks = ['sources', 'campaign', 'content', 'details'];
    const modes = ['main', 'campaign', 'content', 'both'];
    const storageKey = 'huk-order-analytics.ui.v1.' + (config.uiScope || 'default');
    const mode = get('hukoa-report-mode');
    const advanced = get('hukoa-utm-filters');
    let appliedUtm = [];
    const size = 25;
    const node = (tag, text) => {
        const element = document.createElement(tag);
        if (text !== undefined) element.textContent = String(text);
        return element;
    };
    const {__, _x, _n, sprintf} = wp.i18n;
    const filterToggle = node('button');
    filterToggle.type = 'button';
    filterToggle.className = 'hukoa-filter-toggle';
    filterToggle.setAttribute('aria-controls', 'hukoa-filter-body');
    filterToggle.setAttribute('aria-expanded', 'true');
    let firstReportPresented = false, filtersToggledManually = false;
    const selectionSummary = node('small');
    filterToggle.append(node('strong', get('hukoa-filters-title').textContent), selectionSummary);
    get('hukoa-filter-body').before(filterToggle);
    filterToggle.addEventListener('click', () => {
        filtersToggledManually = true;
        filterToggle.setAttribute('aria-expanded', String(filterToggle.getAttribute('aria-expanded') !== 'true'));
    });
    const locale = (() => {
        const language = String(config.locale || 'en_US').split('_').slice(0, 2).join('-');
        try { return Intl.getCanonicalLocales(language)[0]; }
        catch (_) { return 'en-US'; }
    })();
    const trendHost = get('hukoa-trend');
    const trend = trendHost && window.hukoaTrend?.create(trendHost, {locale, sync: syncControl, weekStart: Number(config.weekStart), text: {
        title: __('Order trends', 'huk-order-analytics'),
        metric: __('Metric', 'huk-order-analytics'),
        orders: __('Orders', 'huk-order-analytics'),
        total: __('Total after refunds', 'huk-order-analytics'),
        grouping: __('Group by', 'huk-order-analytics'),
        day: __('Day', 'huk-order-analytics'),
        week: __('Week', 'huk-order-analytics'),
        month: __('Month', 'huk-order-analytics'),
        currency: __('Currency', 'huk-order-analytics'),
        previous: __('Previous periods', 'huk-order-analytics'),
        next: __('Next periods', 'huk-order-analytics'),
        jump: __('Jump to date', 'huk-order-analytics'),
        period: __('Period', 'huk-order-analytics'),
        value: __('Value', 'huk-order-analytics'),
        exact: __('View exact values', 'huk-order-analytics'),
        unavailable: __('Daily Trend is unavailable for this report.', 'huk-order-analytics'),
        empty: __('No orders', 'huk-order-analytics'),
    }});
    const integers = new Intl.NumberFormat(locale, {maximumFractionDigits: 0});
    const decimals = new Intl.NumberFormat(locale, {maximumFractionDigits: 2});
    const decimalSeparator = decimals.formatToParts(1.1).find(part => part.type === 'decimal').value;
    const percent = (value) => value === null ? '—' : `${decimals.format(value)}\u00a0%`;
    // Format server decimal strings without converting monetary values to Number.
    const money = (value, currency) => {
        const parts = /^(-?)(\d+)(?:\.(\d+))?$/.exec(String(value));
        if (!parts) return '—';
        const [, sign, whole, fraction = ''] = parts;
        try {
            const formatter = new Intl.NumberFormat(locale, {style: 'currency', currency, currencyDisplay: 'code',
                minimumFractionDigits: fraction.length, maximumFractionDigits: fraction.length});
            return formatter.formatToParts(sign ? -1n : 1n).map(part => part.type === 'integer' ? integers.format(BigInt(whole))
                : part.type === 'fraction' ? fraction : part.value).join('');
        } catch (_) { return `${sign}${integers.format(BigInt(whole))}${fraction ? decimalSeparator + fraction : ''}\u00a0${currency}`; }
    };
    // The currency is shown in the card heading. Preserve every digit of the server amount.
    const dashboardAmount = value => {
        const parts = /^(-?)(\d+)(?:\.(\d+))?$/.exec(String(value));
        if (!parts) return '—';
        const [, sign, whole, fraction] = parts;
        return integers.formatToParts(sign ? -1n : 1n).map(part => {
            if (part.type !== 'integer') return part.value;
            return integers.format(BigInt(whole)) + (fraction ? decimalSeparator + fraction : '');
        }).join('');
    };
    // WooCommerce already supplies store-local wall time: UTC here prevents a second timezone conversion.
    const date = (value) => {
        const parts = /^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2}):(\d{2}))?(.*)$/.exec(value);
        if (!parts) return value;
        const stamp = new Date(0); stamp.setUTCFullYear(+parts[1], +parts[2] - 1, +parts[3]);
        stamp.setUTCHours(+(parts[4] || 0), +(parts[5] || 0), +(parts[6] || 0), 0);
        return new Intl.DateTimeFormat(locale, {timeZone: 'UTC', year: 'numeric', month: '2-digit', day: '2-digit',
            ...(parts[4] ? {hour: '2-digit', minute: '2-digit', second: '2-digit'} : {})}).format(stamp) + parts[7];
    };
    const colors = {google: '#4285F4', instagram: '#C13584', facebook: '#1877F2', tiktok: '#252525', telegram: '#26A5E4',
        bing: '#008373', youtube: '#E53935', direct: '#64748B', other_search: '#D97706', other_social: '#D97706',
        other_referral: '#D97706', unknown: '#D1D5DB', admin: '#7C3AED',
        yahoo: '#6001D2', duckduckgo: '#DE5833', brave_search: '#C2410C', ecosia: '#317B55',
        pinterest: '#BD081C', linkedin: '#0A66C2', x: '#374151', threads: '#525252', whatsapp: '#168443', viber: '#7360F2',
        chatgpt: '#107D68', gemini: '#6559CB', claude: '#B2593D', perplexity: '#217780', copilot: '#7E3692',
        grok: '#4B526A', deepseek: '#4D6BFE'};
    const customSource = source => typeof source === 'string' && source.startsWith('utm:');
    const label = (source, labels = config.sources) => Object.hasOwn(labels, source) ? labels[source]
        : customSource(source) ? source.slice(4) : labels.unknown;

    function refreshDimension(select, keys, display) {
        const selected = select.value;
        for (const option of select.querySelectorAll('option[data-custom-utm]')) option.remove();
        const available = new Set(keys.filter(customSource).sort());
        if (customSource(selected)) available.add(selected);
        for (const key of available) {
            const option = new Option(display(key), key);
            option.dataset.customUtm = '';
            select.add(option);
        }
        select.value = selected;
    }
    const cell = (row, text) => { const td = node('td', text); row.append(td); return td; };
    const financial = (target, data, key) => {
        const currencies = Object.keys(data).sort();
        if (!currencies.length) target.textContent = '—';
        for (const currency of currencies) { const line = node('span', money(data[currency][key], currency)); line.className = 'hukoa-money-line'; target.append(line); }
    };
    const compareId = (a, b) => BigInt(a.id) < BigInt(b.id) ? -1 : BigInt(a.id) > BigInt(b.id) ? 1 : 0;
    const compareText = (a, b) => a.localeCompare(b, locale);
    const channelLabel = (key) => customSource(key) ? sprintf(/* translators: %s: Custom UTM medium. */ __('Unclassified (%s)', 'huk-order-analytics'), key.slice(4))
        : Object.hasOwn(config.channels, key) ? config.channels[key] : config.channels.unknown;
    const utmLabel = (value, field) => typeof value === 'string' ? value : value === false ? __('Unavailable label', 'huk-order-analytics')
        : field === 'campaign' ? __('No campaign', 'huk-order-analytics') : field === 'content' ? __('No UTM content', 'huk-order-analytics') : __('Missing', 'huk-order-analytics');
    let trendExpanded = null;
    function setBlock(block, expanded) {
        const toggle = get(`hukoa-${block}-toggle`);
        toggle.setAttribute('aria-expanded', String(expanded));
        get(`hukoa-${block}-body`).hidden = !expanded;
        const actions = get(`hukoa-${block}-actions`);
        if (actions) actions.hidden = !expanded;
        toggle.closest('section').classList.toggle('hukoa-collapsed', !expanded);
    }
    function savePreferences() {
        const collapsed = blocks.filter(block => get(`hukoa-${block}-body`).hidden);
        try { localStorage.setItem(storageKey, JSON.stringify({mode: mode.value, collapsed, filtersOpen: advanced.open, trendExpanded})); }
        catch { /* Browser storage can be disabled. */ }
    }
    function restorePreferences() {
        let saved;
        try { saved = JSON.parse(localStorage.getItem(storageKey)); }
        catch { return; }
        if (!saved || typeof saved !== 'object') return;
        if (modes.includes(saved.mode)) { mode.value = saved.mode; syncControl(mode); }
        if (Array.isArray(saved.collapsed)) {
            for (const block of blocks) setBlock(block, !saved.collapsed.includes(block));
        }
        advanced.open = saved.filtersOpen === true;
        if (typeof saved.trendExpanded === 'boolean') trendExpanded = saved.trendExpanded;
    }
    const currentUtm = () => utmFields.map(field => get('hukoa-filter-' + field).value);
    function updateUtmPresentation() {
        const current = currentUtm();
        const applied = report ? appliedUtm : [];
        const count = current.filter(Boolean).length;
        const badge = get('hukoa-utm-filter-count');
        badge.hidden = !count && !applied.some(Boolean);
        badge.textContent = count ? sprintf(/* translators: %s: Number of selected UTM filters. */ __('Selected: %s', 'huk-order-analytics'), integers.format(count)) : __('Report filtered', 'huk-order-analytics');
        get('hukoa-utm-reset').hidden = !count;
        const state = get('hukoa-utm-filter-state');
        const describe = values => values.map((value, index) => value ? sprintf(index === 0 ? /* translators: %s: Selected UTM campaign. */ __('Campaign: %s', 'huk-order-analytics') : /* translators: %s: Selected UTM content label. */ __('Content: %s', 'huk-order-analytics'), value) : '').filter(Boolean).join(' · ');
        const parts = [];
        if (applied.some(Boolean)) parts.push(sprintf(/* translators: %s: Description of the applied UTM filters. */ __('UTM filters applied to this report. %s.', 'huk-order-analytics'), describe(applied)));
        else if (report && count) parts.push(__('The previous report includes all UTM labels.', 'huk-order-analytics'));
        if ((count || applied.some(Boolean)) && current.some((value, index) => value !== (applied[index] || ''))) {
            parts.push(count ? sprintf(/* translators: %s: Description of the selected UTM filters. */ __('Selected for the next report. %s.', 'huk-order-analytics'), describe(current)) : __('UTM filters have been cleared in the form.', 'huk-order-analytics'));
            parts.push(__('Select “Generate report” to apply the changes.', 'huk-order-analytics'));
        }
        state.textContent = parts.join(' ');
        state.hidden = !parts.length;
        const showColumns = mode.value !== 'main' || count > 0 || applied.some(Boolean) || detailUtm !== null;
        const table = get('hukoa-details-table');
        table.classList.toggle('hukoa-details-with-utm', showColumns);
        for (const cell of table.querySelectorAll('[data-hukoa-utm-column]')) cell.hidden = !showColumns;
        const empty = table.querySelector('[data-hukoa-detail-empty]');
        if (empty) empty.colSpan = showColumns ? 13 : 7;
        updateScroll();
    }
    function updateMode() {
        for (const field of utmFields) {
            get(`hukoa-${field}-section`).hidden = mode.value !== 'both' && mode.value !== field;
        }
        advanced.parentElement.toggleAttribute('data-hukoa-utm-view', mode.value !== 'main');
        updateUtmPresentation();
    }
    restorePreferences();
    if (trendHost) {
        const layout = trendHost.closest('.hukoa-root');
        const updateTrendAccordion = () => setBlock('trend', trendExpanded ?? (layout.clientWidth > 767));
        updateTrendAccordion();
        if ('ResizeObserver' in window) {
            new ResizeObserver(() => requestAnimationFrame(updateTrendAccordion)).observe(layout);
        }
        get('hukoa-trend-toggle').addEventListener('click', () => {
            trendExpanded = get('hukoa-trend-body').hidden;
            updateTrendAccordion();
            savePreferences();
        });
    }
    updateMode();
    mode.addEventListener('change', () => { updateMode(); savePreferences(); });
    advanced.addEventListener('toggle', savePreferences);
    for (const block of blocks) {
        get(`hukoa-${block}-toggle`).addEventListener('click', () => {
            setBlock(block, get(`hukoa-${block}-body`).hidden);
            savePreferences();
        });
    }
    get('hukoa-utm-reset').addEventListener('click', () => {
        for (const field of utmFields) {
            const select = get('hukoa-filter-' + field);
            select.value = '';
            syncControl(select);
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }
        advanced.querySelector('summary').focus();
    });
    function notice(text, kind = 'info') {
        get('hukoa-message-text').textContent = text;
        get('hukoa-message').className = `notice notice-${kind} inline`;
        get('hukoa-message').hidden = !text;
        get('hukoa-message').setAttribute('role', kind === 'error' ? 'alert' : 'status');
        get('hukoa-message').setAttribute('aria-live', kind === 'error' ? 'assertive' : 'polite');
    }
    const invalidResponse = __('The server returned an invalid response. Try again later or contact an administrator.', 'huk-order-analytics');
    const diagnostics = get('hukoa-diagnostics');
    if (diagnostics) diagnostics.querySelector('summary').textContent = __('Resource monitor', 'huk-order-analytics');
    const statuses = get('hukoa-statuses');
    const trigger = get('hukoa-status-trigger');
    const panel = get('hukoa-status-panel');
    const picker = get('hukoa-status-picker');
    const checkboxes = [...picker.querySelectorAll('[data-hukoa-status]')];
    function syncStatuses() {
        const selected = new Set([...statuses.selectedOptions].map(option => option.value));
        for (const checkbox of checkboxes) checkbox.checked = selected.has(checkbox.dataset.hukoaStatus);
        trigger.textContent = selected.size === 0 ? __('No statuses selected', 'huk-order-analytics') : selected.size === statuses.options.length
            ? __('All statuses', 'huk-order-analytics') : sprintf(/* translators: %s: Number of selected order statuses. */ _n('%s status selected', '%s statuses selected', selected.size, 'huk-order-analytics'), integers.format(selected.size));
        trigger.setAttribute('aria-invalid', selected.size ? 'false' : 'true');
    }
    function showStatuses(open, restoreFocus = false) {
        panel.hidden = !open; trigger.setAttribute('aria-expanded', String(open));
        if (restoreFocus) trigger.focus();
    }
    // Keep the original form field and request payload, enhance only its presentation.
    statuses.hidden = true; statuses.required = false; picker.hidden = false;
    get('hukoa-status-label').htmlFor = 'hukoa-status-trigger';
    trigger.addEventListener('click', () => showStatuses(panel.hidden));
    trigger.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') { event.preventDefault(); showStatuses(true); checkboxes[0]?.focus(); }
    });
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) { event.preventDefault(); showStatuses(false, true); }
    });
    document.addEventListener('click', event => { if (!picker.contains(event.target)) showStatuses(false); });
    picker.addEventListener('focusout', event => { if (event.relatedTarget && !picker.contains(event.relatedTarget)) showStatuses(false); });
    for (const checkbox of checkboxes) checkbox.addEventListener('change', () => {
        for (const option of statuses.options) if (option.value === checkbox.dataset.hukoaStatus) option.selected = checkbox.checked;
        statuses.dispatchEvent(new Event('change', {bubbles: true}));
    });
    function validateStatuses() {
        syncStatuses();
        if (statuses.selectedOptions.length) return true;
        report = null; get('hukoa-report').hidden = true;
        updateUtmPresentation();
        notice(__('Select at least one status or choose “Select all”.', 'huk-order-analytics'), 'warning');
        return false;
    }
    // Native required validation can prevent submit from firing in a real browser.
    get('hukoa-statuses').addEventListener('change', validateStatuses);
    get('hukoa-statuses').addEventListener('invalid', validateStatuses);
    get('hukoa-statuses-all').addEventListener('click', () => {
        for (const option of statuses.options) option.selected = true;
        statuses.dispatchEvent(new Event('change', {bubbles: true}));
    });
    get('hukoa-statuses-none').addEventListener('click', () => {
        for (const option of statuses.options) option.selected = false;
        statuses.dispatchEvent(new Event('change', {bubbles: true}));
    });
    syncStatuses();
    function summarizeFilters() {
        const parts = [];
        const start = get('hukoa-start').value, end = get('hukoa-end').value;
        if (start && end) parts.push(date(start) + ' – ' + date(end));
        if (statuses.selectedOptions.length !== statuses.options.length) parts.push(trigger.textContent);
        for (const field of form.querySelectorAll('select[name]:not([multiple])')) {
            if (field.name !== 'preset' && field.value) parts.push(field.selectedOptions[0]?.textContent || field.value);
        }
        if (mode.value !== 'main') parts.push(mode.selectedOptions[0]?.textContent || '');
        selectionSummary.textContent = parts.filter(Boolean).join(' · ');
    }
    form.addEventListener('change', () => queueMicrotask(summarizeFilters));
    function updateDates() {
        const dates = config.periods[get('hukoa-preset').value];
        if (dates) { get('hukoa-start').value = dates[0]; get('hukoa-end').value = dates[1]; }
        for (const id of ['hukoa-start', 'hukoa-end']) syncControl(get(id));
        summarizeFilters();
    }
    get('hukoa-preset').addEventListener('change', updateDates);
    for (const id of ['hukoa-start', 'hukoa-end']) get(id).addEventListener('change', () => { get('hukoa-preset').value = 'custom'; syncControl(get('hukoa-preset')); });
    // Keep native controls as the sole source of submitted values and validity.
    function popupFor(trigger, panel) {
        panel.popover = 'auto';
        panel.classList.add('hukoa-picker-popup');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.addEventListener('click', () => {
            if (panel.matches(':popover-open')) { panel.hidePopover(); return; }
            panel.showPopover();
        });
        const align = () => {
            if (!panel.matches(':popover-open')) return;
            const rect = trigger.getBoundingClientRect();
            const bar = get('wpadminbar');
            const top = Math.max(8, (bar?.getBoundingClientRect().bottom || 0) + 8);
            let minimumWidth = panel.classList.contains('hukoa-calendar-popup') ? 300 : 0;
            let leftBound = 8, rightBound = window.innerWidth - 8;
            if (panel.classList.contains('hukoa-sort-menu')) {
                const root = form.closest('.hukoa-root').getBoundingClientRect();
                leftBound = Math.max(leftBound, root.left);
                rightBound = Math.min(rightBound, root.right);
                panel.style.width = 'max-content';
                minimumWidth = panel.getBoundingClientRect().width;
            }
            const width = Math.min(Math.max(rect.width, minimumWidth), rightBound - leftBound);
            const below = window.innerHeight - rect.bottom - 16;
            const above = rect.top - top - 8;
            const flip = below < 220 && above > below;
            panel.style.width = width + 'px';
            panel.style.left = Math.max(leftBound, Math.min(rect.left, rightBound - width)) + 'px';
            panel.style.maxHeight = Math.max(0, flip ? above : window.innerHeight - Math.max(top, rect.bottom + 8) - 8) + 'px';
            panel.style.top = (flip ? Math.max(top, rect.top - panel.offsetHeight - 8) : Math.max(top, rect.bottom + 8)) + 'px';
        };
        panel.addEventListener('toggle', () => {
            const open = panel.matches(':popover-open');
            trigger.setAttribute('aria-expanded', String(open));
            if (open) requestAnimationFrame(align);
            else if (panel.contains(document.activeElement) || document.activeElement === document.body) trigger.focus();
        });
        window.addEventListener('resize', align);
        document.addEventListener('scroll', event => { if (!panel.contains(event.target)) align(); }, true);
    }
    function searchField() {
        const input = node('input');
        input.type = 'search';
        input.placeholder = __('Search options', 'huk-order-analytics');
        input.setAttribute('aria-label', input.placeholder);
        return input;
    }
    if ('showPopover' in HTMLElement.prototype) {
        for (const select of document.querySelectorAll('.hukoa-root select:not([multiple])')) {
            const button = node('button');
            button.type = 'button';
            button.className = 'button hukoa-choice';
            const isSort = select.id.endsWith('-sort');
            const displayOption = value => isSort ? value.replace(/(\S+)\s+([↑↓])/gu, '$1\u00a0$2') : value;
            const title = select.labels[0]?.firstChild?.textContent.trim() || '';
            const popup = node('div');
            popup.id = 'hukoa-choice-' + (select.id || select.name);
            if (isSort) { popup.classList.add('hukoa-sort-menu'); button.classList.add('hukoa-sort-choice'); }
            button.setAttribute('aria-controls', popup.id);
            const search = searchField(), list = node('div');
            list.className = 'hukoa-choice-options';
            popup.append(search, list);
            const searchable = () => select.options.length > 9 || select.name === 'source' || select.id === 'hukoa-detail-source';
            select.labels[0]?.addEventListener('click', event => {
                if (event.target === button || button.contains(event.target)) return;
                event.preventDefault();
                button.focus();
            });
            const sync = () => {
                button.textContent = displayOption(select.selectedOptions[0]?.textContent || '');
                button.setAttribute('aria-label', [title, button.textContent].filter(Boolean).join(': '));
                button.disabled = select.disabled;
                search.hidden = !searchable();
            };
            const render = () => {
                list.replaceChildren();
                const query = search.value.trim().toLocaleLowerCase(locale);
                let last = null;
                for (const option of select.options) {
                    const group = option.parentElement.label || '';
                    if (option.hidden || ![option.text, group].some(text => text.toLocaleLowerCase(locale).includes(query))) continue;
                    if (group && group !== last) list.append(node('strong', group));
                    last = group;
                    const item = node('button', displayOption(option.text));
                    item.type = 'button';
                    item.disabled = option.disabled;
                    item.setAttribute('aria-pressed', String(option.selected));
                    item.addEventListener('click', () => {
                        select.value = option.value;
                        select.dispatchEvent(new Event('change', {bubbles: true}));
                        popup.hidePopover();
                        button.focus();
                    });
                    list.append(item);
                }
                if (!list.children.length) list.append(node('p', __('No matching options', 'huk-order-analytics')));
            };
            select.after(button);
            form.closest('.hukoa-root').append(popup);
            popupFor(button, popup);
            select.hidden = true;
            select.addEventListener('change', sync);
            new MutationObserver(sync).observe(select, {childList: true, subtree: true, attributes: true, attributeFilter: ['disabled']});
            controls.set(select, sync);
            popup.addEventListener('toggle', () => {
                if (!popup.matches(':popover-open')) return;
                search.value = '';
                render();
                if (searchable()) search.focus();
                else (list.querySelector('[aria-pressed="true"]:not(:disabled)') || list.querySelector('button:not(:disabled)'))?.focus();
            });
            search.addEventListener('input', render);
            popup.addEventListener('keydown', event => {
                if (!['ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
                if (event.target === search && ['Home', 'End'].includes(event.key)) return;
                const items = [...list.querySelectorAll('button:not(:disabled)')];
                if (!items.length) return;
                event.preventDefault();
                const index = items.indexOf(document.activeElement);
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1
                    : index < 0 ? (event.key === 'ArrowDown' ? 0 : items.length - 1)
                    : (index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items[next].focus();
            });
            sync();
        }
    }
    if ('showPopover' in HTMLElement.prototype) {
        const today = config.periods.today[0];
        const calendarDate = (year, month, day) => {
            const result = new Date(0);
            result.setUTCFullYear(year, month, day);
            return result;
        };
        const iso = day => day.toISOString().slice(0, 10);
        const displayDate = new Intl.DateTimeFormat(locale, {dateStyle: 'full', timeZone: 'UTC'});
        const monthName = new Intl.DateTimeFormat(locale, {month: 'long', timeZone: 'UTC'});
        const weekday = new Intl.DateTimeFormat(locale, {weekday: 'short', timeZone: 'UTC'});
        const weekStart = Number(config.weekStart) || 0;
        for (const id of ['hukoa-start', 'hukoa-end', 'hukoa-trend-jump']) {
            if (!get(id)) continue;
            const input = get(id), button = node('button'), popup = node('div');
            button.type = 'button';
            button.className = 'button hukoa-choice hukoa-calendar-trigger';
            popup.classList.add('hukoa-calendar-popup');
            const field = input.labels[0].firstChild.textContent.trim();
            const sync = () => {
                const text = input.value ? date(input.value) : (id === 'hukoa-trend-jump' ? '—' : field);
                const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                icon.setAttribute('viewBox', '0 0 24 24');
                icon.setAttribute('aria-hidden', 'true');
                const shape = document.createElementNS(icon.namespaceURI, 'path');
                shape.setAttribute('d', 'M4 6h16v14H4z M8 3v6 M16 3v6 M4 11h16');
                icon.append(shape);
                button.replaceChildren(node('span', text), icon);
                button.setAttribute('aria-label', field + ': ' + text);
                button.setAttribute('aria-invalid', String(!input.validity.valid));
            };
            controls.set(input, sync);
            input.addEventListener('change', sync);
            input.addEventListener('invalid', event => {
                event.preventDefault();
                sync();
                if (form.contains(input)) filterToggle.setAttribute('aria-expanded', 'true');
                button.focus();
                notice(input.validationMessage, 'error');
            });
            popup.id = id + '-calendar';
            button.setAttribute('aria-controls', popup.id);
            const isJump = id === 'hukoa-trend-jump';
            if (!isJump) input.max = today;
            const maxDate = () => input.max || today;
            const clampDate = value => value < input.min ? input.min : value > maxDate() ? maxDate() : value;
            input.after(button);
            form.closest('.hukoa-root').append(popup);
            popupFor(button, popup);
            input.hidden = true;
            sync();
            let active;
            function render(focus = false) {
                const year = active.getUTCFullYear(), month = active.getUTCMonth();
                const first = calendarDate(year, month, 1);
                const toolbar = node('div');
                toolbar.className = 'hukoa-calendar-toolbar';
                const monthSelect = node('select'), yearInput = node('input');
                monthSelect.setAttribute('aria-label', __('Month', 'huk-order-analytics'));
                yearInput.type = 'number';
                yearInput.min = input.min ? Number(input.min.slice(0, 4)) : '1000';
                yearInput.max = Number(maxDate().slice(0, 4));
                yearInput.value = year;
                yearInput.setAttribute('aria-label', __('Year', 'huk-order-analytics'));
                for (let m = 0; m < 12; ++m) monthSelect.add(new Option(monthName.format(calendarDate(year,m,1)), m));
                monthSelect.value = month;
                const moveMonth = delta => {
                    active = calendarDate(year, month + delta, 1);
                    active = new Date(clampDate(iso(active)));
                    render(true);
                };
                for (const [text, title, delta] of [['‹', __('Previous', 'huk-order-analytics'), -1], ['›', __('Next', 'huk-order-analytics'), 1]]) {
                    const arrow = node('button', text);
                    arrow.type = 'button';
                    arrow.setAttribute('aria-label', title);
                    arrow.disabled = delta > 0 ? iso(calendarDate(year,month+1,1)) > maxDate()
                        : Boolean(input.min && iso(calendarDate(year,month,0)) < input.min);
                    arrow.addEventListener('click', () => moveMonth(delta));
                    toolbar.append(arrow);
                }
                toolbar.children[1].before(monthSelect, yearInput);
                monthSelect.addEventListener('change', () => moveMonth(Number(monthSelect.value) - month));
                yearInput.addEventListener('change', () => {
                    if (yearInput.checkValidity() && yearInput.value) moveMonth((Number(yearInput.value) - year) * 12);
                });
                const grid = node('div');
                grid.className = 'hukoa-calendar-grid';
                const start = 1 - (first.getUTCDay() - weekStart + 7) % 7;
                for (let d = 0; d < 7; ++d) grid.append(node('span', weekday.format(calendarDate(year,month,start+d))));
                let target;
                for (let d = start; d < start + 42; ++d) {
                    const day = calendarDate(year,month,d), value = iso(day);
                    const key = node('button', integers.format(day.getUTCDate()));
                    key.type = 'button';
                    key.disabled = value !== clampDate(value);
                    key.setAttribute('aria-label', displayDate.format(day));
                    key.setAttribute('aria-pressed', String(value === input.value));
                    key.classList.toggle('hukoa-adjacent', day.getUTCMonth() !== month);
                    if (value === today) key.setAttribute('aria-current', 'date');
                    key.tabIndex = value === iso(active) ? 0 : -1;
                    if (key.tabIndex === 0) target = key;
                    key.addEventListener('click', () => {
                        input.value = value;
                        input.dispatchEvent(new Event('change', {bubbles: true}));
                        popup.hidePopover();
                        button.focus();
                    });
                    key.addEventListener('keydown', event => {
                        const steps = {ArrowLeft:-1, ArrowRight:1, ArrowUp:-7, ArrowDown:7};
                        if (!Object.hasOwn(steps,event.key)) return;
                        event.preventDefault();
                        day.setUTCDate(day.getUTCDate()+steps[event.key]);
                        if (iso(day) === clampDate(iso(day))) { active = day; render(true); }
                    });
                    grid.append(key);
                }
                const todayButton = node('button', __('Today', 'huk-order-analytics'));
                todayButton.type = 'button';
                todayButton.addEventListener('click', () => {
                    active = new Date(today);
                    render(true);
                });
                popup.replaceChildren(toolbar, grid);
                if (today === clampDate(today)) popup.append(todayButton);
                if (focus) target?.focus();
            }
            popup.addEventListener('toggle', () => {
                if (!popup.matches(':popover-open')) return;
                active = new Date(clampDate(input.value || maxDate()));
                render(true);
            });
        }
    }
    const statusSearch = searchField();
    panel.prepend(statusSearch);
    statusSearch.addEventListener('input', () => {
        const query = statusSearch.value.trim().toLocaleLowerCase(locale);
        for (const checkbox of checkboxes) {
            const item = checkbox.closest('label');
            item.hidden = !item.textContent.toLocaleLowerCase(locale).includes(query);
        }
    });
    const fullTable = get('hukoa-details-table');
    const tableScroll = fullTable.closest('.hukoa-table-scroll');
    const scrollHint = node('p', __('Scroll horizontally to see all UTM columns.', 'huk-order-analytics'));
    scrollHint.className = 'hukoa-scroll-hint';
    scrollHint.id = 'hukoa-horizontal-hint';
    scrollHint.hidden = true;
    tableScroll.before(scrollHint);
    function updateScroll() {
        if (!get('hukoa-horizontal-hint')) return;
        const overflow = tableScroll.clientWidth > 0 && tableScroll.scrollWidth > tableScroll.clientWidth + 1;
        scrollHint.hidden = !overflow || !fullTable.classList.contains('hukoa-details-with-utm');
        if (scrollHint.hidden) tableScroll.removeAttribute('aria-describedby');
        else tableScroll.setAttribute('aria-describedby', scrollHint.id);
    }
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(() => requestAnimationFrame(updateScroll));
        observer.observe(tableScroll);
        observer.observe(fullTable);
    }
    function mobileList(body) {
        const scroll = body.closest('.hukoa-table-scroll');
        scroll.classList.add('hukoa-card-table');
        let list = scroll.nextElementSibling;
        if (!list?.classList.contains('hukoa-mobile-cards')) {
            list = node('div');
            list.className = 'hukoa-mobile-cards';
            scroll.after(list);
        }
        list.replaceChildren();
        return list;
    }
    function cardField(list, name, value) {
        const item = node('div');
        const detail = node('dd');
        detail.append(value);
        item.append(node('dt', name), detail);
        list.append(item);
        return detail;
    }
    function newCard(title, context) {
        const card = node('article');
        card.className = 'hukoa-mobile-card';
        const head = node('header');
        const heading = node('h3');
        heading.append(title);
        head.append(heading);
        if (context) head.append(context);
        card.append(head);
        return card;
    }
    function groupCard(list, group, field, action, actionLabel) {
        const card = newCard(field ? utmLabel(group[field], field) : sourceLabel(group.source));
        const stats = node('dl'); stats.className = 'hukoa-card-stats';
        cardField(stats, __('Count', 'huk-order-analytics'), integers.format(group.count));
        cardField(stats, __('Share', 'huk-order-analytics'), percent(group.share));
        card.append(stats);
        for (const currency of Object.keys(group.currencies).sort()) {
            const values = group.currencies[currency];
            const finance = node('dl'); finance.className = 'hukoa-card-finance';
            cardField(finance, __('Total after refunds', 'huk-order-analytics'), money(values.total, currency));
            cardField(finance, __('Average order value', 'huk-order-analytics'), money(values.average, currency));
            card.append(finance);
        }
        if (field) {
            const meta = node('dl'); meta.className = 'hukoa-card-meta';
            cardField(meta, __('Source', 'huk-order-analytics'), sourceLabel(group.source));
            cardField(meta, __('Channel', 'huk-order-analytics'), channelLabel(group.channel));
            if (field === 'content') cardField(meta, __('UTM campaign', 'huk-order-analytics'), utmLabel(group.campaign, 'campaign'));
            card.append(meta);
        }
        const button = node('button', __('View', 'huk-order-analytics'));
        button.type = 'button'; button.className = 'button';
        button.setAttribute('aria-label', actionLabel);
        button.addEventListener('click', action);
        card.append(button);
        list.append(card);
    }
    function topSource() {
        const card = node('article');
        card.className = 'hukoa-card hukoa-kpi-card';
        card.dataset.metric = 'top-source';
        const maximum = report.groups.reduce((max, group) => Math.max(max, group.count), 0);
        const leaders = maximum ? report.groups.filter(group => group.count === maximum) : [];
        card.append(node('h3', __('Top source', 'huk-order-analytics')));
        if (leaders.length === 1) card.append(sourceLabel(leaders[0].source));
        else if (leaders.length > 1) {
            const disclosure = node('details');
            disclosure.append(node('summary', __('Shared lead', 'huk-order-analytics')));
            const list = node('ul');
            for (const group of leaders) { const item = node('li'); item.append(sourceLabel(group.source)); list.append(item); }
            disclosure.append(list);
            card.append(disclosure);
        } else card.append(node('strong', '—'), node('p', __('No orders', 'huk-order-analytics')));
        if (leaders.length) card.append(node('p', integers.format(maximum) + ' · ' + percent(leaders[0].share)));
        get('hukoa-counts').append(card);
    }
    function sourceLabel(source) {
        const wrapper = node('span'); wrapper.className = 'hukoa-source-label';
        const dot = node('span'); dot.className = 'hukoa-dot'; dot.style.setProperty('--hukoa-source-color', colors[source] || '#D97706');
        dot.setAttribute('aria-hidden', 'true'); wrapper.append(dot, node('span', label(source))); return wrapper;
    }
    function chart(data) {
        const container = get('hukoa-chart'); container.replaceChildren(); container.className = 'hukoa-chart-layout';
        const donut = node('div'); donut.className = 'hukoa-donut';
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg'); svg.setAttribute('viewBox', '0 0 128 128');
        svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', sprintf(/* translators: %s: Order count. */ _n('%s order by source. Values are shown in the legend.', '%s orders by source. Values are shown in the legend.', report.count, 'huk-order-analytics'), integers.format(report.count)));
        const circle = (color) => {
            const part = document.createElementNS(ns, 'circle');
            for (const [key, value] of Object.entries({cx:64, cy:64, r:48, fill:'none', stroke:color, 'stroke-width':14})) part.setAttribute(key, String(value));
            return part;
        };
        svg.append(circle('var(--hukoa-border)')); let offset = 0; const circumference = 2 * Math.PI * 48;
        for (const group of data) {
            if (!report.count || group.count === 0) continue;
            // Geometry only; the displayed counts and percentages come from the server.
            const length = group.count / report.count * circumference;
            const segment = circle(colors[group.source] || '#D97706');
            segment.dataset.source = group.source; segment.setAttribute('stroke-dasharray', `${length} ${circumference - length}`);
            segment.setAttribute('stroke-dashoffset', String(-offset)); segment.setAttribute('transform', 'rotate(-90 64 64)');
            svg.append(segment); offset += length;
        }
        const center = node('div'); center.className = 'hukoa-donut-center'; center.setAttribute('aria-hidden', 'true');
        center.append(node('strong', integers.format(report.count)), node('span', _n('order', 'orders', report.count, 'huk-order-analytics'))); donut.append(svg, center);
        const legend = node('ul'); legend.className = 'hukoa-legend'; legend.setAttribute('aria-label', __('Sources: order counts and shares', 'huk-order-analytics'));
        if (data.length > 8) legend.tabIndex = 0;
        if (!data.length) {
            const item = node('li');
            const empty = node('span', __('No orders match the selected filters.', 'huk-order-analytics'));
            empty.className = 'hukoa-legend-empty';
            item.append(empty);
            legend.append(item);
        }
        for (const group of data) {
            const item = node('li'); item.dataset.source = group.source;
            const count = node('span', integers.format(group.count)); count.className = 'hukoa-legend-count';
            const share = node('span', percent(group.share)); share.className = 'hukoa-legend-share';
            const bar = node('span'); bar.className = 'hukoa-source-track'; bar.setAttribute('aria-hidden', 'true');
            const fill = node('span'); fill.style.width = (report.count ? group.count / report.count * 100 : 0) + '%';
            fill.style.backgroundColor = colors[group.source] || '#D97706';
            bar.append(fill);
            item.append(sourceLabel(group.source), count, share, bar); legend.append(item);
        }
        const legendPanel = node('div');
        legendPanel.className = 'hukoa-legend-panel';
        legendPanel.append(legend);
        if (data.length > 8) {
            const hint = node('p', __('Scroll to see more sources', 'huk-order-analytics'));
            hint.className = 'hukoa-source-scroll-hint';
            hint.id = 'hukoa-source-scroll-hint';
            legend.setAttribute('aria-describedby', hint.id);
            legendPanel.append(hint);
        }
        container.append(donut, legendPanel);
    }
    function sortedGroups() {
        return [...report.groups].sort((a, b) => (get('hukoa-group-sort').value === 'source'
            ? compareText(label(a.source), label(b.source)) : b.count - a.count) || compareText(a.source, b.source));
    }
    function groups() {
        const body = get('hukoa-groups');
        body.replaceChildren();
        const cards = mobileList(body);
        const data = sortedGroups();
        chart(data);
        if (!data.length) {
            const text = __('No orders were found for the selected filters.', 'huk-order-analytics');
            const row = node('tr'); const td = cell(row, text); td.colSpan = 6; body.append(row);
            cards.append(node('p', text));
        }
        for (const group of data) {
            const row = node('tr');
            cell(row).append(sourceLabel(group.source)); cell(row, integers.format(group.count)); cell(row, percent(group.share));
            financial(cell(row), group.currencies, 'total'); financial(cell(row), group.currencies, 'average');
            const action = cell(row); const button = node('button', __('View', 'huk-order-analytics')); button.type = 'button'; button.className = 'button';
            button.setAttribute('aria-label', sprintf(/* translators: %s: Source or UTM group description. */ __('View orders: %s', 'huk-order-analytics'), label(group.source)));
            button.addEventListener('click', () => showDetails(group.source));
            action.append(button); body.append(row);
            groupCard(cards, group, null, () => showDetails(group.source), button.getAttribute('aria-label'));
        }
    }
    function refreshUtmOptions(field, values) {
        const select = get('hukoa-filter-' + field);
        const search = get('hukoa-search-' + field);
        const chosen = select.value;
        const query = search.value.toLocaleLowerCase('uk');
        search.closest('label').hidden = values.length <= 15 && !query;
        const options = document.createDocumentFragment();
        options.append(select.options[0]);
        for (const value of values) {
            if (value !== chosen && !value.toLocaleLowerCase('uk').includes(query)) continue;
            const option = node('option', value);
            option.value = value;
            options.append(option);
        }
        if (chosen && !values.includes(chosen)) {
            const option = node('option', sprintf(/* translators: %s: Filter label that is no longer available. */ __('%s (not in the current selection)', 'huk-order-analytics'), chosen));
            option.value = chosen;
            options.append(option);
        }
        select.replaceChildren(options);
        select.value = chosen;
    }
    const utmOptions = {campaign: [], content: []};
    const exactText = (a, b) => compareText(a, b) || (a < b ? -1 : a > b ? 1 : 0);
    function sortedUtm(field) {
        const sort = get(`hukoa-${field}-sort`).value;
        const data = [...(report.utm_groups?.[field] || [])];
        const amounts = new Map();
        if (sort === 'amount') {
            for (const group of data) {
                const currency = Object.keys(group.currencies).sort()[0];
                // All results use the same server-selected monetary precision.
                amounts.set(group, [currency, BigInt(group.currencies[currency].total.replace('.', ''))]);
            }
        }
        return data.sort((a, b) => {
            if (sort === 'count' && a.count !== b.count) return b.count - a.count;
            if (sort === 'amount') {
                const [leftCurrency, left] = amounts.get(a), [rightCurrency, right] = amounts.get(b);
                const order = compareText(leftCurrency, rightCurrency) || (left > right ? -1 : left < right ? 1 : 0);
                if (order) return order;
            }
            const name = exactText(utmLabel(a[field], field), utmLabel(b[field], field));
            return name || (field === 'content' ? exactText(utmLabel(a.campaign, 'campaign'), utmLabel(b.campaign, 'campaign')) : 0)
                || compareText(a.source, b.source) || compareText(a.channel, b.channel);
        });
    }
    function renderUtm(field) {
        const name = 'hukoa-' + field;
        const body = get(name + '-rows');
        const data = sortedUtm(field);
        const empty = get(name + '-empty');
        empty.textContent = data.length ? __('This selection has no available UTM labels for this section.', 'huk-order-analytics') : __('No orders were found for the selected filters.', 'huk-order-analytics');
        empty.hidden = data.some(group => typeof group[field] === 'string');
        body.closest('.hukoa-table-scroll').hidden = data.length === 0;
        const pages = Math.max(1, Math.ceil(data.length / size));
        const current = utmPages[field];
        get(name + '-nav').hidden = pages === 1;
        get(name + '-page').textContent = sprintf(/* translators: %1$s: Current page. %2$s: Total pages. */ __('Page %1$s of %2$s', 'huk-order-analytics'), integers.format(current), integers.format(pages));
        get(name + '-prev').disabled = current <= 1;
        get(name + '-next').disabled = current >= pages;
        body.replaceChildren();
        const cards = mobileList(body);
        for (const group of data.slice((current - 1) * size, current * size)) {
            const row = node('tr');
            if (field === 'content') cell(row, utmLabel(group.content, 'content'));
            cell(row, utmLabel(group.campaign, 'campaign'));
            cell(row).append(sourceLabel(group.source));
            cell(row, channelLabel(group.channel));
            cell(row, integers.format(group.count));
            cell(row, percent(group.share));
            financial(cell(row), group.currencies, 'total'); financial(cell(row), group.currencies, 'average');
            const button = node('button', __('View', 'huk-order-analytics'));
            button.type = 'button'; button.className = 'button';
            const title = field === 'content' ? `${utmLabel(group.content, 'content')}, ` : '';
            button.setAttribute('aria-label', sprintf(/* translators: %s: Source or UTM group description. */ __('View orders: %s', 'huk-order-analytics'), `${title}${utmLabel(group.campaign, 'campaign')}, ${label(group.source)}, ${channelLabel(group.channel)}`));
            button.addEventListener('click', () => showDetails(group.source, {field, group}));
            cell(row).append(button);
            body.append(row);
            groupCard(cards, group, field, () => showDetails(group.source, {field, group}), button.getAttribute('aria-label'));
        }
    }
    function showDetails(source, selection = null) {
        detailUtm = selection;
        get('hukoa-detail-source').value = source;
        syncControl(get('hukoa-detail-source'));
        page = 1;
        setBlock('details', true);
        savePreferences();
        details();
        const heading = get('hukoa-details-toggle');
        heading.style.setProperty('--hukoa-admin-offset', Math.max(0, get('wpadminbar')?.getBoundingClientRect().bottom || 0) + 12 + 'px');
        heading.focus({preventScroll: true});
        get('hukoa-details-toggle').scrollIntoView({block: 'start'});
    }
    function sortedDetails() {
        const source = get('hukoa-detail-source').value;
        const data = report.rows.filter(row => {
            if (source && row.source !== source) return false;
            if (!detailUtm) return true;
            const {group, field} = detailUtm;
            return row.source === group.source && row.channel === group.channel && row.campaign === group.campaign
                && (field === 'campaign' || row.content === group.content);
        });
        const sort = get('hukoa-detail-sort').value;
        data.sort((a, b) => {
            if (sort === 'id') return compareId(a, b);
            if (sort === 'amount') {
                const currency = compareText(a.currency, b.currency);
                if (currency) return currency;
                const left = BigInt(a.units); const right = BigInt(b.units);
                return (left > right ? -1 : left < right ? 1 : 0) || compareId(a, b);
            }
            return b.created - a.created || compareId(b, a);
        });
        return data;
    }
    function details() {
        const data = sortedDetails();
        get('hukoa-detail-utm-selection').hidden = !detailUtm;
        if (detailUtm) {
            const {group, field} = detailUtm;
            const parts = [utmLabel(group.campaign, 'campaign'), label(group.source), channelLabel(group.channel)];
            if (field === 'content') parts.unshift(utmLabel(group.content, 'content'));
            get('hukoa-detail-utm-label').textContent = parts.join(' · ');
            get('hukoa-detail-utm-count').textContent = sprintf(
                /* translators: %s: Number of matching orders. */
                _n('%s matching order', '%s matching orders', data.length, 'huk-order-analytics'), integers.format(data.length)
            );
        }
        updateExports(data.length);
        const pages = Math.max(1, Math.ceil(data.length / size));
        page = Math.max(1, Math.min(page, pages));
        const body = get('hukoa-details');
        body.replaceChildren();
        const cards = mobileList(body);
        for (const order of data.slice((page - 1) * size, page * size)) {
            const row = node('tr'); const number = cell(row);
            // Server URLs are also checked here; raw metadata is never rendered.
            let link = null;
            if (order.edit_url) {
                try { const url = new URL(order.edit_url); if (url.origin === location.origin && ['https:', 'http:'].includes(url.protocol)) link = url; } catch (_) { /* Use a plain ID. */ }
            }
            if (link) { const a = node('a', `#${order.id}`); a.href = link.href; number.append(a); } else number.textContent = `#${order.id}`;
            cell(row, date(order.date));
            const status = node('mark', config.statuses[order.status] || __('Other status', 'huk-order-analytics'));
            // Badge colors are presentation only; custom statuses remain selectable and neutral.
            status.className = `order-status status-${order.status.replace(/[^a-z0-9_-]/gi, '-')}`; cell(row).append(status);
            cell(row, label(order.source)); cell(row, channelLabel(order.channel));
            cell(row, deviceLabel(order.device)); cell(row, money(order.amount, order.currency));
            for (const key of ['campaign', 'content', ...extraUtm]) {
                const value = cell(row, utmLabel(order[key], key));
                value.dataset.hukoaUtmColumn = '';
                if (typeof order[key] !== 'string' || !order[key]) value.classList.add('hukoa-missing');
            }
            body.append(row);
            const card = newCard(number.firstElementChild?.cloneNode(true) || number.textContent, status.cloneNode(true));
            const timestamp = node('time', date(order.date));
            timestamp.dateTime = order.date_iso || order.date;
            card.append(timestamp);
            const finance = node('dl'); finance.className = 'hukoa-card-finance';
            cardField(finance, __('Total after refunds', 'huk-order-analytics'), money(order.amount, order.currency));
            const meta = node('dl'); meta.className = 'hukoa-card-meta';
            cardField(meta, __('Source', 'huk-order-analytics'), sourceLabel(order.source));
            cardField(meta, __('Channel', 'huk-order-analytics'), channelLabel(order.channel));
            cardField(meta, __('Device', 'huk-order-analytics'), deviceLabel(order.device));
            const disclosure = node('details'); disclosure.className = 'hukoa-mobile-utm';
            disclosure.append(node('summary', __('UTM details', 'huk-order-analytics')));
            const values = node('dl');
            const headings = get('hukoa-details-table').tHead.rows[0].cells;
            ['campaign', 'content', ...extraUtm].forEach((key, index) => {
                const detail = cardField(values, headings[index + 7].textContent, utmLabel(order[key], key));
                if (typeof order[key] !== 'string' || !order[key]) detail.classList.add('hukoa-missing');
            });
            disclosure.append(values);
            card.append(finance, meta, disclosure);
            cards.append(card);
        }
        if (!data.length) {
            const text = __('No orders found.', 'huk-order-analytics');
            const row = node('tr'); cell(row, text).dataset.hukoaDetailEmpty = ''; body.append(row);
            cards.append(node('p', text));
        }
        updateUtmPresentation();
        get('hukoa-page').textContent = sprintf(/* translators: %1$s: Current page. %2$s: Total pages. */ __('Page %1$s of %2$s', 'huk-order-analytics'), integers.format(page), integers.format(pages));
        get('hukoa-range').textContent = data.length ? sprintf(/* translators: %1$s: First visible order. %2$s: Last visible order. %3$s: Total orders. */ _n('Showing %1$s–%2$s of %3$s order', 'Showing %1$s–%2$s of %3$s orders', data.length, 'huk-order-analytics'), integers.format((page - 1) * size + 1), integers.format(Math.min(page * size, data.length)), integers.format(data.length)) : __('No orders', 'huk-order-analytics');
        get('hukoa-prev').disabled = page <= 1; get('hukoa-next').disabled = page >= pages;
    }
    get('hukoa-prev').addEventListener('click', () => { --page; details(); });
    get('hukoa-next').addEventListener('click', () => { ++page; details(); });
    get('hukoa-detail-source').addEventListener('change', () => { detailUtm = null; page = 1; details(); });
    get('hukoa-detail-utm-clear').addEventListener('click', () => showDetails(''));
    get('hukoa-detail-sort').addEventListener('change', () => { page = 1; details(); });
    get('hukoa-group-sort').addEventListener('change', () => { if (report) groups(); });
    const exportSummary = get('hukoa-export-summary');
    const exportDetails = get('hukoa-export-details');
    let filterRevision = 0;
    let snapshotSignature = null;
    const signatureFor = (data) => {
        const filters = new URLSearchParams(data);
        filters.delete('huk_order_analytics_diagnostics');
        return filters.toString();
    };
    const snapshotCurrent = () => report && report.count > 0 && report.rows?.length === report.count
        && Array.isArray(report.period) && report.period.length === 2 && snapshotSignature !== null
        && signatureFor(new FormData(form)) === snapshotSignature;
    function updateExports(detailCount = 0) {
        const valid = Boolean(snapshotCurrent());
        if (!report || snapshotSignature === null) trend?.clear();
        get('hukoa-report-pending').hidden = !report || snapshotSignature !== null;
        exportSummary.disabled = !valid;
        exportDetails.disabled = !valid || detailCount === 0;
        for (const field of utmFields) get(`hukoa-${field}-csv`).disabled = !valid || !report.utm_groups?.[field]?.length;
    }
    for (const event of ['change', 'input']) {
        form.addEventListener(event, (event) => {
            if (event.target.name === 'huk_order_analytics_diagnostics' || !event.target.name) return;
            ++filterRevision;
            snapshotSignature = null;
            updateExports();
            updateUtmPresentation();
        });
    }
    const deviceLabel = (key) => config.devices?.[key] || __('Unknown device', 'huk-order-analytics');
    function renderDevices() {
        const table = get('hukoa-devices');
        table.replaceChildren();
        for (const group of report.devices || []) {
            const row = node('tr');
            const name = node('th', deviceLabel(group.device));
            name.scope = 'row';
            row.append(name);
            cell(row, integers.format(group.count));
            const share = cell(row, percent(group.share));
            if (Number.isFinite(group.share)) {
                const meter = node('span');
                meter.className = 'hukoa-device-meter';
                meter.setAttribute('aria-hidden', 'true');
                const fill = node('span');
                fill.style.width = Math.min(100, Math.max(0, group.share)) + '%';
                meter.append(fill);
                share.append(meter);
            }
            table.append(row);
        }
    }
    // Quote every field. Neutralize spreadsheet formula prefixes before quoting text.
    const extraUtm = ['utm_source', 'utm_medium', 'utm_term', 'utm_id'];
    // CSV display labels have an explicit translation context; keys and raw UTM values stay stable.
    const csvSources = {
        other_search: _x("Other search engines", "CSV source", 'huk-order-analytics'),
        other_social: _x("Other social networks", "CSV source", 'huk-order-analytics'),
        other_referral: _x("Other referral sources", "CSV source", 'huk-order-analytics'),
        direct: _x("Direct traffic", "CSV source", 'huk-order-analytics'),
        admin: _x("Admin dashboard", "CSV source", 'huk-order-analytics'),
        unknown: _x("Unknown source", "CSV source", 'huk-order-analytics'),
    };
    const csvChannels = {
        paid: _x("Paid", "CSV channel", 'huk-order-analytics'),
        organic: _x("Organic search", "CSV channel", 'huk-order-analytics'),
        social: _x("Social networks", "CSV channel", 'huk-order-analytics'),
        referral: _x("Referral", "CSV channel", 'huk-order-analytics'),
        email: _x("Email", "CSV channel", 'huk-order-analytics'),
        affiliate: _x("Affiliate", "CSV channel", 'huk-order-analytics'),
        direct: _x("Direct", "CSV channel", 'huk-order-analytics'),
        admin: _x("Administrative", "CSV channel", 'huk-order-analytics'),
        unknown: _x("Unknown channel", "CSV channel", 'huk-order-analytics'),
    };
    const csvDevices = {
        mobile: _x("Mobile", "CSV device", 'huk-order-analytics'),
        desktop: _x("Desktop", "CSV device", 'huk-order-analytics'),
        tablet: _x("Tablet", "CSV device", 'huk-order-analytics'),
        unknown: _x("Unknown device", "CSV device", 'huk-order-analytics'),
    };
    const csvLabel = source => Object.hasOwn(csvSources, source) ? csvSources[source] : label(source);
    const csvChannel = key => customSource(key)
        ? sprintf(_x("Unclassified (%s)", "CSV channel", 'huk-order-analytics'), key.slice(4))
        : csvChannels[key] || csvChannels.unknown;
    const csvDevice = key => csvDevices[key] || csvDevices.unknown;
    const quoteCsv = (text) => '"' + text.replace(/"/g, '""') + '"';
    function csvText(value) {
        const text = String(value);
        const unsafe = /^[\p{White_Space}\p{Cc}\p{Cf}]*[=+\-@＝＋－＠]/u.test(text) || /^[\t\r\n]/.test(text);
        return quoteCsv(unsafe ? "'" + text : text);
    }
    function csvNumber(value, integer = false) {
        const text = String(value);
        const valid = integer ? /^\d+$/.test(text) : /^-?\d+(?:\.\d+)?$/.test(text);
        if (!valid) throw new Error('Invalid CSV number');
        return quoteCsv(text.replace('.', ','));
    }
    const utmCsv = value => csvText(value === false ? _x("⟦unavailable label⟧", "CSV marker", 'huk-order-analytics') : value ?? '');
    function exportCsv(kind) {
        if (!snapshotCurrent()) { updateExports(); return; }
        try {
            if (!Array.isArray(report.period) || report.period.length !== 2 ||
                !report.period.every(value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value))) {
                throw new Error('Invalid snapshot period');
            }
            const grouped = kind !== 'orders';
            const summary = kind === 'sources';
            const headers = grouped
                ? [...(summary ? [] : kind === 'content' ? [_x("UTM content", "CSV header", 'huk-order-analytics'), _x("UTM campaign", "CSV header", 'huk-order-analytics')] : [_x("UTM campaign", "CSV header", 'huk-order-analytics')]), _x("Source", "CSV header", 'huk-order-analytics'),
                    ...(summary ? [] : [_x("Channel", "CSV header", 'huk-order-analytics')]), _x("Currency", "CSV header", 'huk-order-analytics'), _x("Order count", "CSV header", 'huk-order-analytics'), summary ? _x("Source share, %", "CSV header", 'huk-order-analytics') : _x("Group share, %", "CSV header", 'huk-order-analytics'),
                    _x("Order total after refunds", "CSV header", 'huk-order-analytics'), _x("Average order value", "CSV header", 'huk-order-analytics')]
                : [_x("Order ID", "CSV header", 'huk-order-analytics'), _x("Creation date and time", "CSV header", 'huk-order-analytics'), _x("Status", "CSV header", 'huk-order-analytics'), _x("Source", "CSV header", 'huk-order-analytics'), _x("Channel", "CSV header", 'huk-order-analytics'), _x("Device type", "CSV header", 'huk-order-analytics'), _x("Total after refunds", "CSV header", 'huk-order-analytics'),
                    _x("Currency", "CSV header", 'huk-order-analytics'), _x("UTM campaign", "CSV header", 'huk-order-analytics'), _x("UTM content", "CSV header", 'huk-order-analytics'), _x("UTM Source", "CSV header", 'huk-order-analytics'), _x("UTM Medium", "CSV header", 'huk-order-analytics'), _x("UTM Term", "CSV header", 'huk-order-analytics'), _x("UTM ID", "CSV header", 'huk-order-analytics')];
            const lines = [headers.map(quoteCsv).join(';')];
            if (grouped) {
                for (const group of summary ? sortedGroups() : sortedUtm(kind)) {
                    const dimensions = summary ? [] : kind === 'content'
                        ? [utmCsv(group.content), utmCsv(group.campaign)] : [utmCsv(group.campaign)];
                    dimensions.push(csvText(csvLabel(group.source)));
                    if (!summary) dimensions.push(csvText(csvChannel(group.channel)));
                    for (const currency of Object.keys(group.currencies).sort()) {
                        const amounts = group.currencies[currency];
                        lines.push([...dimensions, csvText(currency), csvNumber(amounts.count, true),
                            csvNumber(group.share), csvNumber(amounts.total), csvNumber(amounts.average)].join(';'));
                    }
                }
            } else {
                for (const order of sortedDetails()) {
                    if (typeof order.date_iso !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/.test(order.date_iso)) {
                        throw new Error('Invalid order timestamp');
                    }
                    lines.push([csvNumber(order.id, true), csvText(order.date_iso), csvText(config.statuses[order.status] || _x("Other status", "CSV marker", 'huk-order-analytics')),
                        csvText(csvLabel(order.source)), csvText(csvChannel(order.channel)),
                        csvText(csvDevice(order.device)), csvNumber(order.amount), csvText(order.currency), utmCsv(order.campaign),
                        utmCsv(order.content), ...extraUtm.map(key => utmCsv(order[key]))].join(';'));
                }
            }
            if (lines.length === 1) return;
            const file = new Blob(['\uFEFF', lines.join('\r\n'), '\r\n'], {type: 'text/csv;charset=utf-8'});
            const url = URL.createObjectURL(file);
            const link = node('a');
            link.href = url;
            link.download = ['huk-order-analytics', kind, ...report.period].join('-') + '.csv';
            document.body.append(link);
            try { link.click(); } finally {
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            }
        } catch {
            notice(__('The CSV could not be prepared. Generate the report again.', 'huk-order-analytics'), 'error');
        }
    }
    exportSummary.addEventListener('click', () => exportCsv('sources'));
    exportDetails.addEventListener('click', () => exportCsv('orders'));
    for (const field of utmFields) {
        const name = 'hukoa-' + field;
        get('hukoa-search-' + field).addEventListener('input', () => refreshUtmOptions(field, utmOptions[field]));
        get(name + '-csv').addEventListener('click', () => exportCsv(field));
        get(name + '-sort').addEventListener('change', () => { utmPages[field] = 1; if (report) renderUtm(field); });
        get(name + '-prev').addEventListener('click', () => { --utmPages[field]; renderUtm(field); });
        get(name + '-next').addEventListener('click', () => { ++utmPages[field]; renderUtm(field); });
    }
    const loader = get('hukoa-loader');
    const elapsed = get('hukoa-elapsed');
    const loadingMessage = get('hukoa-loading-message');
    const clockDigits = new Intl.NumberFormat(locale, {minimumIntegerDigits: 2, useGrouping: false});
    let requestPending = false;
    function startLoader() {
        const start = performance.now();
        const phases = [
            __('Generating report…', 'huk-order-analytics'),
            __('Report generation is in progress.', 'huk-order-analytics'),
            __('Processing the report. Large selections may take longer.', 'huk-order-analytics'),
            __('Report generation is taking longer than usual.', 'huk-order-analytics'),
        ];
        let previous = -1;
        const tick = () => {
            const seconds = Math.floor((performance.now() - start) / 1000);
            elapsed.textContent = clockDigits.format(Math.floor(seconds / 60)) + ':' + clockDigits.format(seconds % 60);
            const phase = seconds >= 30 ? 3 : seconds >= 15 ? 2 : seconds >= 5 ? 1 : 0;
            if (phase !== previous) {
                loadingMessage.textContent = phases[phase];
                previous = phase;
            }
        };
        loader.hidden = false;
        form.setAttribute('aria-busy', 'true');
        tick();
        const timer = window.setInterval(tick, 250);
        return () => {
            window.clearInterval(timer);
            loader.hidden = true;
            loadingMessage.textContent = '';
            form.removeAttribute('aria-busy');
        };
    }
    function renderDiagnostics(data, responseBytes) {
        const policy = data.resource_policy;
        const bytes = value => Number.isFinite(value) ? sprintf(
            /* translators: %s: Number of mebibytes. */ __('%s MiB', 'huk-order-analytics'), decimals.format(value / 1048576)
        ) : null;
        const time = value => Number.isFinite(value) ? sprintf(
            /* translators: %s: Time in seconds. */ __('%s s', 'huk-order-analytics'), decimals.format(value)
        ) : null;
        const rows = [
            [__('Server processing time', 'huk-order-analytics'), time(Number.isFinite(data.total_ms) ? data.total_ms / 1000 : null)],
            [__('Candidate orders', 'huk-order-analytics'), data.candidate_count],
            [__('Processed orders', 'huk-order-analytics'), data.processed_count],
            [__('Batches', 'huk-order-analytics'), data.batch_count],
            [__('Batch size limit', 'huk-order-analytics'), policy?.batch_size],
            [__('SQL queries', 'huk-order-analytics'), data.sql_query_count],
            [__('PHP request peak memory used', 'huk-order-analytics'), bytes(data.current_memory?.request_peak_used_bytes)],
            [__('Report memory growth', 'huk-order-analytics'), bytes(data.build_used_growth_bytes)],
            [__('Report memory growth budget', 'huk-order-analytics'), bytes(data.plugin_used_growth_budget_bytes)],
            [__('PHP memory limit', 'huk-order-analytics'), data.php_memory_limit],
            [__('Report time budget', 'huk-order-analytics'), time(policy?.wall_time_budget_seconds)],
            [__('Candidate limit', 'huk-order-analytics'), policy?.candidate_limit],
            [__('Response size', 'huk-order-analytics'), bytes(responseBytes)],
            [__('Report JSON size limit', 'huk-order-analytics'), bytes(policy?.json_projection_limit_bytes)],
            [__('Resource profile', 'huk-order-analytics'), policy?.effective_profile],
            [__('Processing stage', 'huk-order-analytics'), data.stage],
            [__('Failure code', 'huk-order-analytics'), data.failure_reason],
        ];
        if (typeof data.external_object_cache === 'boolean') {
            rows.push([__('External object cache', 'huk-order-analytics'), data.external_object_cache
                ? __('Enabled', 'huk-order-analytics') : __('Disabled', 'huk-order-analytics')]);
        }
        const target = get('hukoa-diagnostics-data');
        target.replaceChildren();
        for (const [label, value] of rows) {
            if (!(typeof value === 'string' && value) && !Number.isFinite(value)) continue;
            const item = node('div');
            item.append(node('dt', label), node('dd', Number.isFinite(value) ? integers.format(value) : value));
            target.append(item);
        }
        diagnostics.open = false;
        diagnostics.hidden = !target.children.length;
    }
    // Route script-triggered native submits through the same AJAX and validation path.
    form.submit = () => form.requestSubmit();
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (requestPending) return;
        if (!validateStatuses()) { filterToggle.setAttribute('aria-expanded', 'true'); showStatuses(true); trigger.focus(); return; }
        const button = form.querySelector('button[type=submit]');
        requestPending = true;
        button.disabled = true;
        const stopLoader = startLoader();
        report = null; snapshotSignature = null; updateExports(); get('hukoa-report').hidden = true;
        updateUtmPresentation();
        if (diagnostics) {
            diagnostics.hidden = true;
            get('hukoa-diagnostics-data').textContent = '';
        }
        notice('');
        const body = new FormData(form);
        const signature = signatureFor(body);
        const submittedRevision = filterRevision;
        body.set('action', 'huk_order_analytics_report'); body.set('_ajax_nonce', config.nonce);
        let message = invalidResponse;
        try {
            const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body});
            let result;
            let responseBytes;
            if (diagnostics && body.get('huk_order_analytics_diagnostics') === '1') {
                const bytes = await response.arrayBuffer();
                responseBytes = bytes.byteLength;
                result = JSON.parse(new TextDecoder().decode(bytes));
            } else {
                result = await response.json();
            }
            if (!result || typeof result.success !== 'boolean' || !result.data || typeof result.data !== 'object') {
                throw new Error('INVALID_RESPONSE');
            }
            if (!validateStatuses()) return;
            if (filterRevision !== submittedRevision || signatureFor(new FormData(form)) !== signature) {
                notice(__('Filters changed while the report was being generated. Generate the report again.', 'huk-order-analytics'), 'error');
                return;
            }
            if (diagnostics && responseBytes !== undefined && result.data.diagnostics) {
                renderDiagnostics(result.data.diagnostics, responseBytes);
            }
            if (!response.ok || !result.success) {
                if (!result.success && [403, 409, 422, 500, 503].includes(response.status) && typeof result.data.message === 'string') {
                    message = result.data.message;
                }
                notice(message, 'error');
                return;
            }
            report = result.data; snapshotSignature = signature; page = 1; detailUtm = null; get('hukoa-detail-source').value = '';
            syncControl(get('hukoa-detail-source'));
            const reportSources = report.groups.map(group => group.source);
            refreshDimension(form.elements.namedItem('source'), report.custom_options?.source ?? reportSources, label);
            refreshDimension(form.elements.namedItem('channel'), report.custom_options?.channel ?? [], channelLabel);
            refreshDimension(get('hukoa-detail-source'), reportSources, label);
            appliedUtm = utmFields.map(field => body.get(field));
            const unavailable = [];
            for (const field of utmFields) {
                utmOptions[field] = [...(report.utm_options?.[field] || [])].sort(exactText);
                const chosen = get('hukoa-filter-' + field).value;
                if (chosen && !utmOptions[field].includes(chosen)) unavailable.push(field === 'campaign' ? __('UTM campaign', 'huk-order-analytics') : __('UTM content', 'huk-order-analytics'));
                refreshUtmOptions(field, utmOptions[field]);
                utmPages[field] = 1;
                renderUtm(field);
            }
            get('hukoa-counts').replaceChildren(); get('hukoa-financial').replaceChildren();
            const unknownCount = report.groups.find(group => group.source === 'unknown')?.count || 0;
            for (const [metric, title, value, hint] of [['orders', __('Orders', 'huk-order-analytics'), integers.format(report.count), __('For the selected filters', 'huk-order-analytics')],
                ['coverage', __('Orders with attribution data', 'huk-order-analytics'), percent(report.coverage), sprintf(/* translators: %s: Order count. */ _n('Share of %s order. The source may still be unknown.', 'Share of %s orders. The source may still be unknown.', report.count, 'huk-order-analytics'), integers.format(report.count))],
                ['unknown', __('Unknown source', 'huk-order-analytics'), integers.format(unknownCount), sprintf(/* translators: %s: Percentage of orders. */ __('%s of selected orders', 'huk-order-analytics'), percent(report.unknown))]]) {
                const card = node('article');
                card.className = 'hukoa-card hukoa-kpi-card';
                card.dataset.metric = metric;
                const number = node('strong', value);
                number.className = 'hukoa-kpi-value';
                const help = node('p', hint);
                help.className = 'hukoa-muted hukoa-kpi-hint';
                card.append(node('h3', title), number, help);
                get('hukoa-counts').append(card);
            }
            topSource();
            if (!Object.keys(report.currencies).length) {
                const card = node('div'); card.className = 'hukoa-card';
                card.append(node('p', __('Total after refunds: 0', 'huk-order-analytics')), node('p', __('Average order value: —', 'huk-order-analytics'))); get('hukoa-financial').append(card);
            }
            for (const currency of Object.keys(report.currencies).sort()) {
                const data = report.currencies[currency]; const card = node('article'); card.className = 'hukoa-card hukoa-financial-card'; card.dataset.currency = currency;
                const values = node('dl');
                if (['total', 'average'].every(key => dashboardAmount(data[key]).length <= 12)) {
                    values.classList.add('hukoa-finance-compact');
                }
                for (const [title, key] of [[__('Total after refunds', 'huk-order-analytics'), 'total'], [__('Average order value', 'huk-order-analytics'), 'average']]) {
                    const item = node('div');
                    const amount = dashboardAmount(data[key]);
                    const number = node('dd', amount);
                    number.style.setProperty('--hukoa-amount-length', String(amount.length));
                    item.append(node('dt', title), number);
                    values.append(item);
                }
                card.append(node('h3', currency), values); get('hukoa-financial').append(card);
            }
            get('hukoa-generated').textContent = sprintf(/* translators: %s: Report generation date and time. */ __('Generated: %s. Generate the report again to see new changes.', 'huk-order-analytics'), date(report.generated));
            notice(report.quality ? sprintf(/* translators: %s: Count of orders with data quality warnings. */ _n('%s order needs attention: attribution data is duplicated, invalid or conflicting, or refunds exceed the order total. The sources may be unknown.', '%s orders need attention: attribution data is duplicated, invalid or conflicting, or refunds exceed the order total. The sources may be unknown.', report.quality, 'huk-order-analytics'), integers.format(report.quality)) : '', 'warning');
            if (unavailable.length) notice(sprintf(/* translators: %s: Filter labels that are not available in this report. */ __('The selected labels were kept but do not match the current filters: %s.', 'huk-order-analytics'), unavailable.join(', ')), 'warning');
            renderDevices(); groups(); details(); get('hukoa-report').hidden = false;
            trend?.show(report);
            if (!firstReportPresented) {
                firstReportPresented = true;
                if (!filtersToggledManually) {
                    const moveFocus = filterToggle.getClientRects().length && form.contains(document.activeElement);
                    filterToggle.setAttribute('aria-expanded', 'false');
                    if (moveFocus) filterToggle.focus();
                }
            }
            get('hukoa-utm-first-report').hidden = true;
            get('hukoa-utm-help').hidden = false;
            for (const field of utmFields) get('hukoa-filter-' + field).setAttribute('aria-describedby', 'hukoa-utm-help');
        } catch {
            report = null; snapshotSignature = null; updateExports();
            get('hukoa-report').hidden = true;
            updateUtmPresentation();
            notice(invalidResponse, 'error');
        }
        finally {
            stopLoader();
            requestPending = false;
            button.disabled = false;
        }
    });
    updateDates();
})();
