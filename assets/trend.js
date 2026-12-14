/* Local Daily Trend preview. Aggregation is based on dev/phase-5.6/trend.cjs. */
window.hukoaTrend = (() => {
'use strict';

// Interpret dates as civil calendar labels. UTC arithmetic avoids browser-zone and DST shifts.
const DAY = 86400000;
function civil(label) {
    const time = /^\d{4}-\d{2}-\d{2}$/.test(label) ? Date.parse(label + 'T00:00:00Z') : NaN;
    if (!Number.isFinite(time) || new Date(time).toISOString().slice(0, 10) !== label) {
        throw new RangeError('Invalid civil date');
    }
    return time;
}
const label = time => new Date(time).toISOString().slice(0, 10);
function formatUnits(units, precision) {
    const unit = 10n ** BigInt(6 - precision);
    const magnitude = units < 0n ? -units : units;
    const value = (magnitude + unit / 2n) / unit;
    const digits = String(value).padStart(precision + 1, '0');
    const sign = units < 0n && value !== 0n ? '-' : '';
    return sign + (precision ? digits.slice(0, -precision) + '.' + digits.slice(-precision) : digits);
}
function aggregate(report, grouping, weekStart) {
    if (!['day', 'week', 'month'].includes(grouping) || !Number.isInteger(weekStart) || weekStart < 0 || weekStart > 6) {
        throw new RangeError('Invalid grouping');
    }
    if (!Array.isArray(report.rows) || report.rows.length !== report.count || report.rows.length > 10000) {
        throw new RangeError('Incomplete report');
    }
    const first = civil(report.period[0]), last = civil(report.period[1]);
    if (last < first) throw new RangeError('Invalid period');
    const bucketStart = day => {
        const date = new Date(day);
        if (grouping === 'month') date.setUTCDate(1);
        if (grouping === 'week') date.setUTCDate(date.getUTCDate() - (date.getUTCDay() - weekStart + 7) % 7);
        return date.getTime();
    };
    const firstBucket = bucketStart(first);
    const lastBucket = bucketStart(last);
    const monthIndex = time => {
        const d = new Date(time);
        return d.getUTCFullYear() * 12 + d.getUTCMonth();
    };
    const step = grouping === 'week' ? 7 * DAY : DAY;
    const index = time => grouping === 'month'
        ? monthIndex(time) - monthIndex(firstBucket) : (time - firstBucket) / step;
    const count = index(lastBucket) + 1;
    // Keep long empty ranges virtual. Only periods with orders need stored aggregates.
    const occupied = new Map();
    const totals = new Map();
    for (const row of report.rows) {
        if (typeof row.date_iso !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d\d:\d\d:\d\d[+-]\d\d:\d\d$/.test(row.date_iso)
            || typeof row.units !== 'string' || !/^-?\d{1,19}$/.test(row.units) || typeof row.currency !== 'string') {
            throw new RangeError('Incomplete order');
        }
        const day = civil(row.date_iso.slice(0, 10));
        if (day < first || day > last) throw new RangeError('Order outside report period');
        const key = index(bucketStart(day));
        if (!occupied.has(key)) occupied.set(key, {orders: 0, currencies: new Map()});
        const bucket = occupied.get(key), units = BigInt(row.units);
        ++bucket.orders;
        bucket.currencies.set(row.currency, (bucket.currencies.get(row.currency) ?? 0n) + units);
        totals.set(row.currency, (totals.get(row.currency) ?? 0n) + units);
    }
    for (const [currency, units] of totals) {
        const expected = report.currencies[currency]?.total;
        if (typeof expected !== 'string' || !/^-?\d+(?:\.\d{1,6})?$/.test(expected)
            || formatUnits(units, expected.split('.')[1]?.length ?? 0) !== expected) {
            throw new RangeError('Currency total does not reconcile');
        }
    }
    if (Object.keys(report.currencies).length !== totals.size) throw new RangeError('Currency set does not reconcile');
    function at(i) {
        if (!Number.isInteger(i) || i < 0 || i >= count) throw new RangeError('Period outside report');
        const startOf = n => {
            if (grouping !== 'month') return firstBucket + n * step;
            const d = new Date(firstBucket);
            d.setUTCMonth(d.getUTCMonth() + n);
            return d.getTime();
        };
        return {
            from: label(Math.max(first, startOf(i))),
            to: label(Math.min(last, startOf(i + 1) - DAY)),
            orders: occupied.get(i)?.orders ?? 0,
            currencies: occupied.get(i)?.currencies ?? new Map(),
        };
    }
    return {count, occupied: occupied.size, at};
}



    function create(host, {text, locale, weekStart, sync}) {
        const SIZE = 31;
        const make = (tag, value) => {
            const element = document.createElement(tag);
            if (value !== undefined) element.textContent = value;
            return element;
        };
        const select = (name, options) => {
            const label = make('label', name);
            const input = make('select');
            for (const [key, value] of options) input.add(new Option(value, key));
            label.append(input);
            return {label, input};
        };
        const button = text => {
            const element = make('button', text);
            element.type = 'button';
            element.className = 'button';
            return element;
        };
        const control = (title, input) => {
            const label = make('label', title);
            label.append(input);
            return label;
        };
        host.querySelector('#hukoa-trend-toggle').textContent = text.title;
        const metric = select(text.metric, [['orders', text.orders], ['total', text.total]]);
        const grouping = select(text.grouping, [['day', text.day], ['week', text.week], ['month', text.month]]);
        const currency = select(text.currency, []);
        metric.input.id = 'hukoa-trend-metric';
        grouping.input.id = 'hukoa-trend-grouping';
        currency.input.id = 'hukoa-trend-currency';
        const filters = make('div'); filters.className = 'hukoa-trend-controls';
        filters.append(metric.label, grouping.label, currency.label);
        const graph = make('div'); graph.className = 'hukoa-trend-graph';
        const dates = make('p'); dates.className = 'hukoa-trend-range';
        const tooltip = make('p'); tooltip.className = 'hukoa-trend-tooltip';
        tooltip.setAttribute('role', 'status');

        const previous = button(text.previous), next = button(text.next);
        previous.setAttribute('aria-label', text.previous); next.setAttribute('aria-label', text.next);
        previous.dataset.label = text.previous; next.dataset.label = text.next;
        previous.classList.add('hukoa-trend-previous'); next.classList.add('hukoa-trend-next');
        const jump = make('input'); jump.type = 'date'; jump.id = 'hukoa-trend-jump';
        const slider = make('input'); slider.type = 'range'; slider.min = '1';
        const navigation = make('div'); navigation.className = 'hukoa-trend-controls';
        const jumpLabel = control(text.jump, jump), sliderLabel = control(text.period, slider);
        navigation.classList.add('hukoa-trend-navigation');
        filters.classList.add('hukoa-trend-filters');
        navigation.append(previous, next, jumpLabel, sliderLabel);

        const exact = make('details');
        exact.append(make('summary', text.exact));
        const table = make('table'); table.className = 'widefat striped hukoa-trend-table';
        const head = table.createTHead().insertRow();
        for (const name of [text.period, text.value]) {
            const th = make('th', name); th.scope = 'col'; head.append(th);
        }
        const valueHeader = head.lastElementChild;
        const body = table.createTBody();
        exact.append(table);
        const message = make('p');
        const content = make('div'); content.append(filters, dates, graph, tooltip, navigation, exact);
        host.querySelector('#hukoa-trend-body').append(message, content);
        graph.append(tooltip);

        const integers = new Intl.NumberFormat(locale);
        const compact = new Intl.NumberFormat(locale, {notation:'compact',maximumFractionDigits:1});
        let groupingChosen = false, lastWidth = 0;
        const shortDate = new Intl.DateTimeFormat(locale, {month:'short',day:'numeric',timeZone:'UTC'});
        const fullDate = new Intl.DateTimeFormat(locale, {dateStyle:'medium',timeZone:'UTC'});
        const asDate = key => new Date(key + 'T00:00:00Z');
        let report, series, offset, selected, anchorDate, visible = [];
        const cache = new Map();
        const value = bucket => metric.input.value === 'orders' ? BigInt(bucket.orders) : bucket.currencies.get(currency.input.value) ?? 0n;
        const precision = () => report.currencies[currency.input.value]?.total.split('.')[1]?.length ?? 0;
        const exactValue = (n, withCurrency = true) => {
            if (metric.input.value === 'orders') return integers.format(n);
            const [whole, fraction] = formatUnits(n, precision()).split('.');
            // Render signed zero correctly and preserve every fractional digit.
            const sign = whole.startsWith('-') ? '-' : '';
            const decimal = new Intl.NumberFormat(locale).formatToParts(1.1).find(part => part.type === 'decimal').value;
            return sign + integers.format(BigInt(whole.replace('-', ''))) + (fraction ? decimal + fraction : '') + (withCurrency ? '\u00a0' + currency.input.value : '');
        };
        const describe = bucket => {
            const first = fullDate.format(asDate(bucket.from));
            return bucket.from === bucket.to ? first : first + ' – ' + fullDate.format(asDate(bucket.to));
        };

        const metricLabel = () => metric.input.selectedOptions[0].text;
        function pointDescription(bucket) {
            return describe(bucket) + ' · ' + metricLabel() + ': ' + exactValue(value(bucket));
        }
        const bucketContains = (bucket, key) => key >= bucket.from && key <= bucket.to;
        function placeTooltip() {
            const point = graph.querySelector('circle.selected');
            if (!point || !graph.clientWidth) return;
            const rect = graph.getBoundingClientRect(), dot = point.getBoundingClientRect();
            const left = Math.max(4, Math.min(dot.left + dot.width/2 - rect.left - tooltip.offsetWidth/2, rect.width-tooltip.offsetWidth-4));
            const above = dot.top-rect.top-tooltip.offsetHeight-8;
            tooltip.style.left=left+'px';
            tooltip.style.top=(above>=4?above:Math.min(rect.height-tooltip.offsetHeight-4,dot.bottom-rect.top+8))+'px';
        }
        function pick(i, announce = true) {
            selected = i;
            anchorDate = anchorDate && bucketContains(visible[i], anchorDate) ? anchorDate : visible[i].from;
            slider.value = String(i + 1);
            const bucket = visible[i];
            const description = pointDescription(bucket);
            slider.setAttribute('aria-valuetext', description);
            if (announce) tooltip.textContent = description;
            graph.querySelectorAll('circle').forEach((circle, index) => circle.classList.toggle('selected', index === i));
            placeTooltip();
        }
        function draw() {
            const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
            lastWidth = graph.clientWidth;
            const width = Math.max(230, lastWidth || 600);
            svg.setAttribute('viewBox', '0 0 '+width+' 168');
            svg.setAttribute('role', 'img');
            svg.setAttribute('aria-label', metric.input.selectedOptions[0].text + ' · ' + dates.textContent);
            const add = (tag, attributes, value, parent = svg) => {
                const element = document.createElementNS(svg.namespaceURI, tag);
                for (const [key, val] of Object.entries(attributes)) element.setAttribute(key, val);
                if (value !== undefined) element.textContent = value;
                parent.append(element);
                return element;
            };
            const values = visible.map(value);
            const quantum = metric.input.value === 'orders' ? 1n : 10n ** BigInt(6-precision());
            const low = values.reduce((a,b)=>b<a?b:a,0n), high = values.reduce((a,b)=>b>a?b:a,0n);
            const minimum = ((high-low+4n*quantum-1n)/(4n*quantum)||1n)*quantum;
            const decade = 10n ** BigInt(String(minimum).length-1);
            const tick = [1n,2n,5n,10n].map(n=>n*decade).find(n=>n>=minimum);
            const bottom = -((-low+tick-1n)/tick)*tick;
            const top = high===0n && low===0n ? tick*4n : ((high+tick-1n)/tick)*tick;
            const scale = top-bottom;
            const axisLabel = n => {
                const whole = metric.input.value === 'orders' ? n : n / 1000000n;
                const plain = exactValue(n,false);
                return plain.length > 10 && (whole >= 1000n || whole <= -1000n) ? compact.format(whole) : plain;
            };
            const ticks = [];
            for (let n=bottom;n<=top;n+=tick) ticks.push([n,axisLabel(n)]);
            const left = Math.min(94, Math.max(32, ...ticks.map(([,t])=>t.length*7+7)));
            const right = width-12;
            const x = index => visible.length===1 ? (left+right)/2 : left + index*(right-left)/(visible.length-1);
            const y = n => 14 + Number((top-n)*116000n/scale)/1000;
            for (const [level,name] of ticks) {
                add('line',{x1:left,x2:right,y1:y(level),y2:y(level),class:level===0n?'baseline':'grid'});
                add('text',{x:left-5,y:y(level)+4,'text-anchor':'end',class:'y-tick'},name);
            }
            add('polyline',{points:values.map((n,i)=>x(i)+','+y(n)).join(' '),class:'series'});
            // phpcs:ignore Squiz.PHP.DisallowSizeFunctionsInLoops.Found -- Array length is constant-time; this immutable local series is bounded to 31 visible points. No expensive size function is called.
            for (let i=0;i<values.length;i++) {
                const point=add('circle',{cx:x(i),cy:y(values[i]),r:2.6});
                point.addEventListener('pointerenter',()=>pick(i));
                point.addEventListener('click',()=>pick(i));
                add('title',{},pointDescription(visible[i]),point);
            }
            const segments=Math.max(1,Math.min(values.length-1,Math.floor((right-left)/65),5));
            const labels=new Set(Array.from({length:segments+1},(_,i)=>Math.round(i*(values.length-1)/segments)));
            for (const i of labels) {
                add('text',{x:x(i),y:153,'text-anchor':visible.length===1?'middle':i===0?'start':i===values.length-1?'end':'middle'},
                    (grouping.input.value==='month' ? new Intl.DateTimeFormat(locale,{month:'short',timeZone:'UTC'}) : shortDate).format(asDate(visible[i].from)));
            }
            graph.replaceChildren(svg, tooltip);
        }
        function render() {
            const start = performance.now();
            visible = Array.from({length:Math.min(SIZE, series.count-offset)}, (_,i)=>series.at(offset+i));
            dates.textContent = describe({from:visible[0].from,to:visible[visible.length-1].to});
            previous.disabled = offset === 0;
            next.disabled = offset + visible.length >= series.count;
            const fits = series.count <= SIZE;
            previous.hidden = next.hidden = jumpLabel.hidden = fits;
            slider.max = String(visible.length);
            slider.disabled = visible.length === 1;
            currency.label.hidden = metric.input.value === 'orders';
            draw();
            renderExact();
            pick(Math.min(selected,visible.length-1));
            // Bounded measurement entries for the local validation preview.
            performance.clearMeasures('hukoa-trend-render');
            performance.measure('hukoa-trend-render',{start,end:performance.now()});
        }
        function renderExact() {
            body.replaceChildren();
            valueHeader.textContent = metricLabel() + (metric.input.value === 'total' ? ' · ' + currency.input.value : '');
            if (!exact.open) return;
            for (const bucket of visible) {
                const row = body.insertRow();
                const heading = make('th',describe(bucket)); heading.scope = 'row';
                row.append(heading);
                row.insertCell().textContent = exactValue(value(bucket));
            }
        }
        function refresh(targetDate) {
            try {
                const key = grouping.input.value;
                if (!cache.has(key)) {
                    const start = performance.now();
                    cache.set(key, aggregate(report,key,weekStart));
                    performance.clearMeasures('hukoa-trend-aggregate');
                    performance.measure('hukoa-trend-aggregate',{start,end:performance.now()});
                }
                series = cache.get(key);
                if (targetDate) locate(targetDate);
                content.hidden = false;
                message.hidden = true;
                render();
            } catch {
                content.hidden = true;
                message.textContent = text.unavailable;
                message.hidden = false;
            }
        }
        if ('ResizeObserver' in window) {
            new ResizeObserver(() => requestAnimationFrame(() => {
                if (!host.hidden && !content.hidden && visible.length && graph.clientWidth && graph.clientWidth !== lastWidth) {
                    draw();pick(selected,false);
                }
            })).observe(graph);
        }
        function locate(date) {
            let lo=0, hi=series.count-1;
            while(lo<hi) {
                const middle=Math.floor((lo+hi)/2);
                if(series.at(middle).to<date)lo=middle+1;else hi=middle;
            }
            offset=Math.floor(lo/SIZE)*SIZE;selected=lo-offset;anchorDate=date;
        }
        grouping.input.addEventListener('change',()=>{groupingChosen=true;refresh(anchorDate);});
        metric.input.addEventListener('change',refresh);
        currency.input.addEventListener('change',refresh);
        previous.addEventListener('click',()=>{offset=Math.max(0,offset-SIZE);selected=0;refresh();});
        next.addEventListener('click',()=>{offset+=SIZE;selected=0;refresh();});
        slider.addEventListener('input',()=>pick(Number(slider.value)-1));
        exact.addEventListener('toggle',renderExact);
        jump.addEventListener('change',()=>{
            if (!series || !jump.value || !jump.validity.valid) return;
            locate(jump.value);refresh();
        });
        return {
            clear() {
                report = series = null;
                cache.clear();
                host.hidden = true;
                exact.open = false;
                graph.replaceChildren();
                body.replaceChildren();
            },
            show(snapshot) {
                this.clear();
                host.hidden = false;
                report = snapshot;
                if (!snapshot.count) {
                    content.hidden = true;message.hidden = false;message.textContent = text.empty;
                    return;
                }
                const prior=currency.input.value;
                currency.input.replaceChildren(...Object.keys(report.currencies).sort().map(code=>new Option(code,code)));
                if (report.currencies[prior]) currency.input.value=prior;
                [jump.min,jump.max]=report.period;
                jump.value='';
                if (!groupingChosen) {
                    const days = 1 + (civil(jump.max) - civil(jump.min)) / DAY;
                    grouping.input.value = days <= 31 ? 'day' : days <= 183 ? 'week' : 'month';
                }
                sync(grouping.input); sync(currency.input); sync(jump);
                anchorDate=report.period[0];
                offset=selected=0;
                refresh();
            },
        };
    }

    return {create};
})();
